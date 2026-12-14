<?php

declare(strict_types=1);

namespace App\Services\DoorLocks;

use App\Data\DoorLocks\StaffDoorLockSettingsData;
use App\Data\DoorLocks\StaffDoorPasscodeData;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;

final class DoorLockSettingsPage
{
    public function __invoke(Property $property): StaffDoorLockSettingsData
    {
        $connection = DoorLockConnection::query()->where('property_id', $property->id)->first(['username', 'enabled', 'last_synced_at']);
        $locks = DoorLock::query()->where('property_id', $property->id)->orderBy('name')->orderBy('id')
            ->get(['id', 'room_id', 'name', 'battery_percent', 'has_gateway', 'available']);
        $rooms = $property->rooms()->active()->ordered()->get(['id', 'number']);
        $pins = DoorPasscode::query()->where('property_id', $property->id)->orderByDesc('id')
            ->paginate(25, ['id', 'door_lock_id', 'reservation_unit_id', 'status', 'failure', 'valid_from', 'valid_until'], 'passcodes_page');
        $reservations = $pins->isEmpty() ? collect() : ReservationUnit::query()->where('property_id', $property->id)
            ->whereIntegerInRaw('id', $pins->getCollection()->pluck('reservation_unit_id')->all())->pluck('reservation_id', 'id');

        return new StaffDoorLockSettingsData(
            connection: $connection === null ? null : [
                'username' => $connection->username,
                'enabled' => $connection->enabled,
                'lastSyncedAt' => $connection->last_synced_at?->toIso8601String(),
            ],
            locks: array_values($locks->map(static fn (DoorLock $lock): array => [
                'id' => $lock->id,
                'roomId' => $lock->room_id,
                'name' => $lock->name,
                'batteryPercent' => $lock->battery_percent,
                'hasGateway' => $lock->has_gateway,
                'available' => $lock->available,
            ])->all()),
            rooms: array_values($rooms->map(static fn (Room $room): array => ['id' => $room->id, 'number' => $room->number])->all()),
            passcodes: [
                'data' => array_values($pins->getCollection()->map(
                    static fn (DoorPasscode $pin): StaffDoorPasscodeData => StaffDoorPasscodeData::fromModel($pin, $reservations[$pin->reservation_unit_id]),
                )->all()),
                'currentPage' => $pins->currentPage(),
                'lastPage' => $pins->lastPage(),
                'total' => $pins->total(),
            ],
        );
    }
}
