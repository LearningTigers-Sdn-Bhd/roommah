<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use Carbon\CarbonImmutable;

final class RoomOutOfService
{
    public function roomBlock(Room $room, CarbonImmutable $date): ?RoomBlock
    {
        $day = $date->toDateString();

        return RoomBlock::query()
            ->where('property_id', $room->property_id)
            ->where('room_id', $room->id)
            ->whereNull('bed_id')
            ->whereNull('completed_at')
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day)
            ->first();
    }

    public function bedBlock(Bed $bed, CarbonImmutable $date): ?RoomBlock
    {
        $bed->loadMissing('room');
        $day = $date->toDateString();

        return RoomBlock::query()
            ->where('property_id', $bed->room->property_id)
            ->where('room_id', $bed->room_id)
            ->where(static fn ($q) => $q->whereNull('bed_id')->orWhere('bed_id', $bed->id))
            ->whereNull('completed_at')
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day)
            ->first();
    }
}
