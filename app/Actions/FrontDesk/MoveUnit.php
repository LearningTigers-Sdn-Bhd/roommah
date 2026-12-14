<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\AssignmentResult;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Events\FrontDesk\StayRoomChanged;
use App\Events\Reservations\ReservationChanged;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Availability\DayUseAvailability;
use App\Services\Availability\FreeUnits;
use App\Services\BusinessDates\CurrentBusinessDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Moves a Confirmed or CheckedIn unit to another room or bed from a given night onward under lock.
 * First assignment requires no reason; reassignment requires a reason. Preserves earlier nights and booked prices.
 */
final class MoveUnit
{
    public function __construct(
        private FreeUnits $freeUnits,
        private DayUseAvailability $dayUseAvailability,
        private CurrentBusinessDate $currentBusinessDate,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        Room|Bed $target,
        CarbonInterface $fromNight,
        string $reason,
    ): AssignmentResult {
        return DB::transaction(function () use ($actor, $unit, $target, $fromNight, $reason): AssignmentResult {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);
            $isBed = $target instanceof Bed;
            $targetRoom = $isBed ? $target->room()->firstOrFail() : $target;

            if ($targetRoom->property_id !== $locked->property_id) {
                return AssignmentResult::refused($isBed ? AssignmentResult::REFUSAL_BED_NOT_FOUND : AssignmentResult::REFUSAL_ROOM_NOT_FOUND);
            }

            $targetTypeId = $targetRoom->room_type_id;
            $types = RoomType::query()
                ->where('property_id', $locked->property_id)
                ->whereIn('id', array_unique([$locked->room_type_id, $targetTypeId]))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            /** @var RoomType $targetType */
            $targetType = $types[$targetTypeId];

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_UNIT_NOT_OPEN);
            }

            if ($locked->stay_type === StayType::DayUse) {
                return $this->moveDayUse($actor, $locked, $target, $reason);
            }

            $from = CarbonImmutable::instance($fromNight)->startOfDay();
            $atFrom = $locked->nights()->whereDate('date', $from->toDateString())->first();
            $isFirstAssignment = $atFrom !== null && $atFrom->room_id === null && $atFrom->bed_id === null;

            if (! $isFirstAssignment && trim($reason) === '') {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_REASON_REQUIRED);
            }

            if ($from->lt($locked->arrival_date->toImmutable()->startOfDay()) || $from->gte($locked->departure_date->toImmutable()->startOfDay())) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_NIGHT_INVALID);
            }

            $businessDate = $this->currentBusinessDate->date($locked->property);

            if ($businessDate !== null && $from->lt($businessDate->startOfDay())) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_NIGHT_IN_PAST);
            }

            $wantedSellUnit = $isBed ? SellUnit::Bed : SellUnit::Room;

            if ($targetType->sell_unit !== $wantedSellUnit || ! $this->freeUnits->isSellable($targetType, $target->id)) {
                return AssignmentResult::refused($isBed ? AssignmentResult::REFUSAL_BED_NOT_FOUND : AssignmentResult::REFUSAL_ROOM_NOT_FOUND);
            }

            $changesType = $targetTypeId !== $locked->room_type_id;
            $oldRoomTypeId = $locked->room_type_id;

            if ($changesType) {
                if ($targetType->sell_unit !== $types[$locked->room_type_id]->sell_unit
                    || ! $locked->ratePlan()->firstOrFail()->roomTypes()->whereKey($targetTypeId)->exists()) {
                    return AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_TYPE_NOT_ALLOWED);
                }

                if (! $from->equalTo($locked->arrival_date->toImmutable()->startOfDay())) {
                    return AssignmentResult::refused(AssignmentResult::REFUSAL_WHOLE_STAY_REQUIRED);
                }
            }

            $nights = $locked->nights()->whereDate('date', '>=', $from->toDateString())->get();

            if (! $changesType && $nights->every(static fn (UnitNight $n): bool => ($isBed ? $n->bed_id : $n->room_id) === $target->id)) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_UNCHANGED);
            }

            $taken = $this->freeUnits->firstTakenNight(
                $targetType,
                $target->id,
                $from,
                $locked->departure_date,
                $locked->id,
                $locked->arrival_time,
                $locked->departure_time,
            );

            if ($taken !== null) {
                return AssignmentResult::refused($isBed ? AssignmentResult::REFUSAL_BED_NOT_FREE : AssignmentResult::REFUSAL_ROOM_NOT_FREE, $taken);
            }

            $locked->nights()->whereDate('date', '>=', $from->toDateString())->update([
                'room_id' => $isBed ? null : $target->id,
                'bed_id' => $isBed ? $target->id : null,
            ]);

            if ($changesType) {
                $locked->room_type_id = $targetTypeId;
                $locked->save();

                $firstNight = $locked->arrival_date->toDateString();
                $lastNight = $locked->departure_date->subDay()->toDateString();
                event(new ReservationChanged($locked->property_id, $firstNight, $lastNight, $oldRoomTypeId, $locked->rate_plan_id));
                event(new ReservationChanged($locked->property_id, $firstNight, $lastNight, $targetTypeId, $locked->rate_plan_id));
            }

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_moved')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'from_night' => $from->toDateString(),
                    'room_id' => $isBed ? null : $target->id,
                    'bed_id' => $isBed ? $target->id : null,
                    'room_type_id' => $targetTypeId,
                    'reason' => trim($reason) === '' ? null : trim($reason),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Unit moved');

            StayRoomChanged::dispatch($locked->property_id, $locked->id);

            return AssignmentResult::assigned();
        });
    }

    private function moveDayUse(User $actor, ReservationUnit $locked, Room|Bed $target, string $reason): AssignmentResult
    {
        $reason = trim($reason);

        if ($reason === '') {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_REASON_REQUIRED);
        }

        $dayUse = $locked->dayUse()->lockForUpdate()->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($locked->property);

        if ($businessDate !== null && $businessDate->toDateString() > $dayUse->date->toDateString()) {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_NIGHT_IN_PAST);
        }

        if (! $target instanceof Room || ! $this->freeUnits->isSellable($target->roomType()->firstOrFail(), $target->id)) {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_NOT_FOUND);
        }

        if ($target->room_type_id !== $locked->room_type_id) {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_TYPE_NOT_ALLOWED);
        }

        if ($dayUse->room_id === $target->id) {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_UNCHANGED);
        }

        Room::query()->where('property_id', $locked->property_id)->lockForUpdate()->findOrFail($target->id);
        $roomType = RoomType::query()->where('property_id', $locked->property_id)->findOrFail($locked->room_type_id);

        if (! $this->dayUseAvailability->isFree($roomType, $target->id, $dayUse->date, $dayUse->starts_at, $dayUse->ends_at, $locked->id)) {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_NOT_FREE, $dayUse->date);
        }

        $dayUse->room_id = $target->id;
        $dayUse->save();

        StayRoomChanged::dispatch($locked->property_id, $locked->id);

        return AssignmentResult::assigned();
    }
}
