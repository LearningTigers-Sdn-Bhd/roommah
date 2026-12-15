<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Events\FrontDesk\StayCheckedIn;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\CheckInGuards;
use App\Services\FrontDesk\StayDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Checks a Confirmed unit in atomically under row lock, posting undated add-ons, day-use blocks, and missed nights.
 */
final class CheckInUnit
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private StayDay $stayDay,
        private CheckInGuards $guards,
        private AutoAssignRooms $autoAssignRooms,
        private CheckInPostings $postings,
        private SyncReservationStatus $syncReservationStatus,
    ) {}

    public function __invoke(
        ?User $actor,
        ReservationUnit $unit,
        bool $withoutCard = false,
        ?string $creditOverrideReason = null,
        ?CarbonImmutable $asOf = null,
        ?CarbonImmutable $stayNight = null,
    ): UnitStayResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $withoutCard, $creditOverrideReason, $asOf, $stayNight): UnitStayResult {
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

                if (! $locked->status->canTransitionTo(UnitStatus::CheckedIn)) {
                    return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
                }

                $property = $locked->property()->with('settings')->firstOrFail();
                $businessDate = $this->currentBusinessDate->date($property);

                if ($businessDate === null) {
                    return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
                }

                $today = $businessDate->toDateString();
                $checkInDay = $stayNight?->toDateString()
                    ?? $asOf?->toDateString()
                    ?? $this->stayDay->forCheckIn($locked, $businessDate)->toDateString();

                if ($checkInDay < $locked->arrival_date->toDateString()) {
                    return UnitStayResult::refused(UnitStayResult::REFUSAL_ARRIVAL_NOT_REACHED);
                }

                $isDayUse = $locked->stay_type === StayType::DayUse;

                if ($isDayUse ? $checkInDay > $locked->arrival_date->toDateString() : $checkInDay >= $locked->departure_date->toDateString()) {
                    return UnitStayResult::refused(UnitStayResult::REFUSAL_STAY_ENDED);
                }

                [$roomId, $bedId] = $this->resolveInventory($actor, $locked, $property, $isDayUse, $checkInDay);

                if ($roomId === null && $bedId === null) {
                    throw new UnitStayRefused(UnitStayResult::refused(UnitStayResult::REFUSAL_NO_ROOM_ASSIGNED));
                }

                if (! $withoutCard && $this->guards->missingCards($locked, $property) > 0) {
                    throw new UnitStayRefused(UnitStayResult::refused(UnitStayResult::REFUSAL_CARD_MISSING));
                }

                if ($this->guards->needsNationality($locked)) {
                    throw new UnitStayRefused(UnitStayResult::refused(UnitStayResult::REFUSAL_NATIONALITY_REQUIRED));
                }

                $company = $locked->reservation()->with('company')->firstOrFail()->company;
                $overridden = $this->guards->creditExceeded($company);

                if ($overridden && (trim((string) $creditOverrideReason) === '' || ! $actor?->can(PermissionEnum::CompanyCreditOverride->value))) {
                    throw new UnitStayRefused(UnitStayResult::refused(UnitStayResult::REFUSAL_CREDIT_LIMIT_EXCEEDED));
                }

                $locked->status = UnitStatus::CheckedIn;
                $locked->checked_in_at = $asOf ?? now();
                $locked->save();

                if ($isDayUse) {
                    $this->postings->postForDayUse($actor, $locked, $today, $asOf === null ? null : $checkInDay);
                } else {
                    $this->postings->postForOvernight($actor, $locked);
                }

                if ($overridden && $company !== null) {
                    $this->guards->recordCreditOverride($actor, $company, (string) $creditOverrideReason, 'check_in');
                }

                activity()
                    ->performedOn($locked->reservation)
                    ->causedBy($actor)
                    ->event('reservation.unit_checked_in')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'reservation_unit_id' => $locked->id,
                        'room_id' => $roomId,
                        'bed_id' => $bedId,
                        'without_card' => $withoutCard,
                        'business_date' => $asOf === null ? $checkInDay : $today,
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Unit checked in');

                ($this->syncReservationStatus)($locked->reservation);

                StayCheckedIn::dispatch($locked->property_id, $locked->id);

                return UnitStayResult::done($locked);
            });
        } catch (UnitStayRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function resolveInventory(?User $actor, ReservationUnit $locked, Property $property, bool $isDayUse, string $checkInDay): array
    {
        if ($isDayUse) {
            $roomId = $locked->dayUse()->value('room_id');

            return [$roomId === null ? null : (int) $roomId, null];
        }

        $tonight = $locked->nights()->whereDate('date', $checkInDay)->first();

        if ($tonight !== null && $tonight->room_id === null && $tonight->bed_id === null && (bool) $property->settings?->auto_assign_rooms) {
            ($this->autoAssignRooms)($actor, $locked);
            $tonight = $locked->nights()->whereDate('date', $checkInDay)->first();
        }

        if ($tonight === null || ($tonight->room_id === null && $tonight->bed_id === null)) {
            return [null, null];
        }

        return [$tonight->room_id, $tonight->bed_id];
    }
}
