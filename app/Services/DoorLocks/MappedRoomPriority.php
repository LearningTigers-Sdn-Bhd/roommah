<?php

declare(strict_types=1);

namespace App\Services\DoorLocks;

use App\Enums\Property\PropertyStatus;
use App\Features\DoorLocks;
use App\Models\DoorLocks\DoorLock;
use App\Models\Property\Property;
use App\Services\FrontDesk\Contracts\RoomAssignmentPriority;
use Laravel\Pennant\Feature;

final class MappedRoomPriority implements RoomAssignmentPriority
{
    public function preferredRoomIds(int $propertyId): array
    {
        $property = Property::query()->findOrFail($propertyId);

        if ($property->status !== PropertyStatus::Live || ! Feature::for($property)->active(DoorLocks::class)) {
            return [];
        }

        return array_values(DoorLock::query()->where('door_locks.property_id', $propertyId)
            ->join('door_lock_connections', 'door_lock_connections.property_id', '=', 'door_locks.property_id')
            ->where('door_lock_connections.enabled', true)
            ->where('available', true)->where('has_gateway', true)->whereNotNull('room_id')
            ->pluck('room_id')->map(static fn (mixed $id): int => (int) $id)->all());
    }
}
