<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Enums\Reservations\StayType;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Services\Availability\DayUseAvailability;
use App\Services\Availability\FreeUnits;
use Carbon\CarbonImmutable;

final class ReadyArrivalRoom
{
    public function __construct(private FreeUnits $freeUnits, private DayUseAvailability $dayUse) {}

    /** @return array{room: int|null, bed: int|null} */
    public function assignment(ReservationUnit $unit, CarbonImmutable $day): array
    {
        if ($unit->stay_type === StayType::DayUse) {
            return ['room' => $unit->dayUse()->whereNull('released_at')->first(['room_id'])?->room_id, 'bed' => null];
        }

        $night = $unit->nights()->where('date', $day->toDateString())->first(['room_id', 'bed_id']);

        return ['room' => $night?->room_id, 'bed' => $night?->bed_id];
    }

    /** @param array{room: int|null, bed: int|null} $assignment */
    public function isReady(ReservationUnit $unit, CarbonImmutable $day, array $assignment, bool $lock = false): bool
    {
        $roomType = RoomType::query()->where('property_id', $unit->property_id)->active()->whereKey($unit->room_type_id)->first();
        if ($roomType === null || ($assignment['room'] === null && $assignment['bed'] === null)) {
            return false;
        }

        $beds = Bed::query()->active()->whereHas('room', static fn ($room) => $room->where('property_id', $unit->property_id)->where('room_type_id', $roomType->id));
        $bed = $assignment['bed'] === null ? null : $beds->whereKey($assignment['bed'])->first();
        if ($assignment['bed'] !== null && $bed === null) {
            return false;
        }

        $roomId = $bed->room_id ?? $assignment['room'];
        $rooms = Room::query()->active()->where('property_id', $unit->property_id)->where('room_type_id', $roomType->id)->whereKey($roomId);
        $room = ($lock ? $rooms->lockForUpdate() : $rooms)->first();
        if ($room === null || ! $this->clean($room, $bed, $lock)) {
            return false;
        }

        if ($unit->stay_type === StayType::DayUse) {
            $block = $unit->dayUse()->whereNull('released_at')->first();

            return $block !== null && $this->dayUse->isFree($roomType, $room->id, $day, $block->starts_at, $block->ends_at, $unit->id);
        }

        $id = $bed->id ?? $room->id;

        return $this->freeUnits->isSellable($roomType, $id)
            && $this->freeUnits->firstTakenNight($roomType, $id, $day, $day->addDay(), $unit->id, $unit->arrival_time, $unit->departure_time) === null;
    }

    public function canAutoAssign(ReservationUnit $unit): bool
    {
        if ($unit->stay_type !== StayType::Overnight || ! $unit->property->settings?->auto_assign_rooms) {
            return false;
        }

        $type = RoomType::query()->where('property_id', $unit->property_id)->active()->whereKey($unit->room_type_id)->first();
        if ($type === null) {
            return false;
        }

        $free = array_map(
            static fn ($candidate): int => $candidate->id,
            $this->freeUnits->forStay($type, $unit->arrival_date, $unit->departure_date, $unit->id, $unit->arrival_time, $unit->departure_time),
        );
        if ($free === []) {
            return false;
        }

        $ready = [HousekeepingStatus::Clean, HousekeepingStatus::Inspected];

        return $type->sell_unit === SellUnit::Bed
            ? BedStatus::query()->whereIn('bed_id', $free)->whereIn('status', $ready)
                ->whereHas('bed.room', static fn ($rooms) => $rooms->where('property_id', $unit->property_id))->exists()
            : RoomStatus::query()->whereIn('room_id', $free)->whereIn('status', $ready)
                ->whereHas('room', static fn ($rooms) => $rooms->where('property_id', $unit->property_id))->exists();
    }

    private function clean(Room $room, ?Bed $bed, bool $lock): bool
    {
        $roomStatuses = RoomStatus::query()->where('room_id', $room->id);
        $roomStatus = ($lock ? $roomStatuses->lockForUpdate() : $roomStatuses)->first();
        if ($roomStatus === null) {
            return false;
        }

        if ($bed === null) {
            return $roomStatus->status !== HousekeepingStatus::Dirty;
        }

        $bedStatuses = BedStatus::query()->where('bed_id', $bed->id);
        $bedStatus = ($lock ? $bedStatuses->lockForUpdate() : $bedStatuses)->first();

        return $bedStatus !== null && $bedStatus->status !== HousekeepingStatus::Dirty;
    }
}
