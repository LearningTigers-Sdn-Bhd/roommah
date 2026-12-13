<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\FolioStatusResult;
use App\Actions\Reservations\CloseFolio;
use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Events\FrontDesk\StayCheckedOut;
use App\Jobs\FrontDesk\SendStayCheckOutEmailJob;
use App\Models\Folio\Folio;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\CheckOutSettlement;
use App\Services\FrontDesk\StayDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/**
 * Checks a CheckedIn unit out atomically under lock, closing settled open Unit folios,
 * updating room/bed housekeeping state, syncing reservation status, and queuing check-out email after commit.
 */
final class CheckOutUnit
{
    public const string MUTE_EMAIL_CONTEXT = 'front_desk.mute_checkout_email';

    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private SyncReservationStatus $syncReservationStatus,
        private CloseFolio $closeFolio,
        private CheckOutSettlement $checkOutSettlement,
        private StayDay $stayDay,
        private PostPendingNight $postPendingNight,
    ) {}

    public function __invoke(
        ?User $actor,
        ReservationUnit $unit,
        ?CarbonImmutable $asOf = null,
        bool $skipBalanceCheck = false,
        bool $sameDayLeaver = false,
    ): UnitStayResult {
        try {
            return DB::transaction(fn (): UnitStayResult => $this->checkOut($actor, $unit, $asOf, $skipBalanceCheck, $sameDayLeaver));
        } catch (UnitStayRefused $refused) {
            return $refused->result;
        }
    }

    private function checkOut(
        ?User $actor,
        ReservationUnit $unit,
        ?CarbonImmutable $asOf,
        bool $skipBalanceCheck,
        bool $sameDayLeaver,
    ): UnitStayResult {
        $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

        if (! $locked->status->canTransitionTo(UnitStatus::CheckedOut)) {
            return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
        }

        $property = $locked->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);

        if ($businessDate === null) {
            return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $today = $businessDate->toDateString();
        $stayDay = $skipBalanceCheck || $asOf !== null || $locked->stay_type === StayType::DayUse
            ? $today
            : $this->stayDay->forCheckOut($property, $businessDate)->toDateString();

        $leavesOnArrival = $sameDayLeaver
            && $locked->arrival_date->toDateString() === $today
            && $locked->departure_date->toDateString() === $businessDate->addDay()->toDateString();

        if ($stayDay < $locked->departure_date->toDateString() && ! $leavesOnArrival) {
            return UnitStayResult::refused(UnitStayResult::REFUSAL_BEFORE_DEPARTURE_DATE);
        }

        if (! $skipBalanceCheck && $asOf === null) {
            ($this->postPendingNight)($actor, $locked, $leavesOnArrival);
        }

        if (! $skipBalanceCheck) {
            $folios = $this->checkOutSettlement->folios($locked);
            $incoming = $this->checkOutSettlement->incomingScheduled($locked, $folios);

            if ($incoming !== []) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_RECEIVES_SCHEDULED_CHARGES, $incoming);
            }

            $unsettled = $folios->contains(fn (Folio $folio): bool => ! $this->checkOutSettlement->settledBalance($folio)->isZero());

            if ($unsettled) {
                return UnitStayResult::refused(
                    UnitStayResult::REFUSAL_BALANCE_NOT_SETTLED,
                    $this->checkOutSettlement->heldForOtherRooms($locked, $folios),
                );
            }
        }

        $locked->status = UnitStatus::CheckedOut;
        $locked->checked_out_at = $asOf ?? now();
        $locked->save();

        $this->vacateDayUse($locked, $property->settings->time_zone ?? (string) config('app.timezone'));

        if (! $skipBalanceCheck && $actor !== null) {
            foreach ($this->openUnitFolios($locked) as $folio) {
                $closed = ($this->closeFolio)($actor, $property, $locked->reservation, $folio);

                if ($closed->refusal === FolioStatusResult::REFUSAL_RECEIVES_SCHEDULED) {
                    throw new UnitStayRefused(UnitStayResult::refused(UnitStayResult::REFUSAL_RECEIVES_SCHEDULED_CHARGES));
                }

                if ($closed->isRefused()) {
                    throw new UnitStayRefused(UnitStayResult::refused(UnitStayResult::REFUSAL_BALANCE_NOT_SETTLED));
                }
            }
        }

        [$roomId, $bedId] = $this->placeOf($locked, $today);

        if (! $skipBalanceCheck) {
            $this->markRoomAfterCheckOut($actor, $roomId, $bedId, $today, (bool) $property->settings?->auto_clean_on_check_out);
        }

        activity()
            ->performedOn($locked->reservation)
            ->causedBy($actor)
            ->event('reservation.unit_checked_out')
            ->withProperties([
                'property_id' => $locked->property_id,
                'reservation_unit_id' => $locked->id,
                'room_id' => $roomId,
                'bed_id' => $bedId,
                'business_date' => $locked->departure_date->toDateString() === $today ? $today : $stayDay,
            ])
            ->tap(static function (Activity $activity) use ($locked): void {
                $activity->property_id = $locked->property_id;
            })
            ->log('Unit checked out');

        ($this->syncReservationStatus)($locked->reservation);

        StayCheckedOut::dispatch($locked->property_id, $locked->id);

        if (! $skipBalanceCheck && $asOf === null && Context::getHidden(self::MUTE_EMAIL_CONTEXT) !== true) {
            SendStayCheckOutEmailJob::dispatch($locked->property_id, $locked->id);
        }

        return UnitStayResult::done($locked);
    }

    /**
     * @return Collection<int, Folio>
     */
    private function openUnitFolios(ReservationUnit $unit): Collection
    {
        return Folio::query()
            ->where('property_id', $unit->property_id)
            ->where('reservation_unit_id', $unit->id)
            ->where('type', FolioType::Unit->value)
            ->where('status', FolioStatus::Open->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function markRoomAfterCheckOut(?User $actor, ?int $roomId, ?int $bedId, string $today, bool $autoClean): void
    {
        if ($roomId === null && $bedId !== null) {
            $resolvedRoomId = Bed::query()->whereKey($bedId)->value('room_id');
            $roomId = $resolvedRoomId !== null ? (int) $resolvedRoomId : null;
        }

        if ($roomId === null) {
            return;
        }

        $otherOccupant = UnitNight::query()
            ->whereDate('date', $today)
            ->where(static fn ($nights) => $nights
                ->where('room_id', $roomId)
                ->orWhereIn('bed_id', Bed::query()->where('room_id', $roomId)->select('id')))
            ->whereHas('reservationUnit', static fn ($units) => $units->where('status', UnitStatus::CheckedIn->value))
            ->exists();

        if ($bedId !== null) {
            BedStatus::query()->where('bed_id', $bedId)->update([
                'status' => $autoClean ? HousekeepingStatus::Clean : HousekeepingStatus::Dirty,
                'last_changed_by' => $actor?->id,
                'last_changed_at' => now(),
            ]);

            $activeBedStatuses = BedStatus::query()
                ->whereHas('bed', static fn ($q) => $q->where('room_id', $roomId)->active())
                ->pluck('status');

            if ($otherOccupant) {
                $summary = HousekeepingStatus::Dirty;
            } elseif ($activeBedStatuses->isNotEmpty()) {
                $summary = match (true) {
                    $activeBedStatuses->contains(HousekeepingStatus::Dirty) => HousekeepingStatus::Dirty,
                    $activeBedStatuses->every(static fn (HousekeepingStatus $s): bool => $s === HousekeepingStatus::Inspected) => HousekeepingStatus::Inspected,
                    default => HousekeepingStatus::Clean,
                };
            } else {
                $summary = null;
            }

            if ($summary !== null) {
                RoomStatus::query()->where('room_id', $roomId)->update([
                    'status' => $summary,
                    'last_changed_by' => $actor?->id,
                    'last_changed_at' => now(),
                ]);
            }

            return;
        }

        $cleanRoom = $autoClean && ! $otherOccupant;

        RoomStatus::query()->where('room_id', $roomId)->update([
            'status' => $cleanRoom ? HousekeepingStatus::Clean : HousekeepingStatus::Dirty,
            'last_changed_by' => $actor?->id,
            'last_changed_at' => now(),
        ]);
    }

    private function vacateDayUse(ReservationUnit $unit, string $timeZone): void
    {
        if ($unit->stay_type !== StayType::DayUse || $unit->checked_out_at === null) {
            return;
        }

        $block = $unit->dayUse()->first();

        if ($block === null) {
            return;
        }

        $leftAt = $unit->checked_out_at->setTimezone($timeZone);

        if ($leftAt->toDateString() !== $block->date->toDateString() || $leftAt->format('H:i:00') >= $block->ends_at) {
            return;
        }

        $halfHour = $leftAt->setTime($leftAt->hour, $leftAt->minute < 30 ? 0 : 30)->format('H:i:00');
        $block->forceFill(['vacated_at' => max($halfHour, $block->starts_at)])->save();
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function placeOf(ReservationUnit $unit, string $today): array
    {
        if ($unit->stay_type === StayType::DayUse) {
            $roomId = $unit->dayUse()->value('room_id');

            return [$roomId === null ? null : (int) $roomId, null];
        }

        $night = $unit->nights()
            ->whereDate('date', '<=', $today)
            ->where(static fn ($q) => $q->whereNotNull('room_id')->orWhereNotNull('bed_id'))
            ->orderByDesc('date')
            ->first();

        if ($night === null) {
            return [null, null];
        }

        if ($night->room_id !== null) {
            return [$night->room_id, null];
        }

        $roomId = Bed::query()->whereKey($night->bed_id)->value('room_id');

        return [$roomId === null ? null : (int) $roomId, $night->bed_id];
    }
}
