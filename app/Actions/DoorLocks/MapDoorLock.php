<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Enums\DoorLocks\PasscodeStatus;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MapDoorLock
{
    public function __construct(private QueueStaffDoorLockReconciliation $reconcile) {}

    public function __invoke(Property $property, int $lockId, ?int $roomId): void
    {
        DB::transaction(function () use ($property, $lockId, $roomId): void {
            $connection = DoorLockConnection::query()->where('property_id', $property->id)->lockForUpdate()->firstOrFail();
            $locks = DoorLock::query()->where('property_id', $property->id);
            $lock = (clone $locks)->lockForUpdate()->findOrFail($lockId);
            if ($lock->room_id === $roomId) {
                return;
            }

            if ($roomId !== null) {
                $property->rooms()->active()->select('id')->findOrFail($roomId);
                if ($locks->where('room_id', $roomId)->exists()) {
                    throw ValidationException::withMessages(['room_id' => __('That room already has a door lock.')]);
                }
            }

            if (DoorPasscode::query()->where('property_id', $property->id)->where('door_lock_id', $lock->id)
                ->whereIn('status', PasscodeStatus::unresolved())->exists()) {
                throw ValidationException::withMessages(['room_id' => __('Remove outstanding door PINs before changing this lock’s room.')]);
            }

            $previousRoomId = $lock->room_id;
            $lock->update(['room_id' => $roomId]);
            activity()->performedOn($lock)->event('door-locks.room-mapped')
                ->withProperties(['previous_room_id' => $previousRoomId, 'room_id' => $roomId])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log('Door lock room mapping changed');

            if ($connection->enabled && $lock->available) {
                ($this->reconcile)($property, array_values(array_filter([$previousRoomId, $roomId])));
            }
        });
    }
}
