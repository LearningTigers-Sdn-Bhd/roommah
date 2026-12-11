<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Models\Rooms\RoomType;

/**
 * Locks one room type row for a write that gives a room that type. Locks are taken in the
 * order property, room types, rooms, beds, so the property row is locked by the caller first.
 */
final class LockRoomType
{
    public function __invoke(int $roomTypeId, int $propertyId): ?RoomType
    {
        return RoomType::query()
            ->where('property_id', $propertyId)
            ->whereKey($roomTypeId)
            ->lockForUpdate()
            ->first();
    }
}
