<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Exceptions\ActionRefused;
use App\Integrations\Ttlock\TtlockGateway;
use App\Integrations\Ttlock\TtlockLock;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SyncDoorLocks
{
    public function __construct(
        private TtlockGateway $gateway,
        private DoorLockAccessToken $accessToken,
        private QueueStaffDoorLockReconciliation $reconcile,
    ) {}

    public function __invoke(Property $property): int
    {
        $connection = DoorLockConnection::query()->where('property_id', $property->id)->first();
        if ($connection === null) {
            throw ActionRefused::because(__('Connect your TTLock account first.'));
        }

        // Refresh takes this same lock. Once reacquired, read the latest token in case staff reconnected in between.
        ($this->accessToken)($connection);

        [$count, $rooms, $locks] = Cache::lock('door-locks:connection:'.$property->id, 75)->block(5, function () use ($property, $connection): array {
            $inventory = $this->gateway->locks($connection->refresh()->access_token);

            try {
                [$rooms, $locks] = DB::transaction(fn (): array => $this->saveInventory($property, $connection, $inventory));
            } catch (UniqueConstraintViolationException) {
                // The provider lock ID is globally unique; a concurrent sync may have imported it elsewhere.
                throw ActionRefused::because(__('Some TTLock locks are registered elsewhere. Check which locks this account can access.'));
            }

            return [count($inventory), $rooms, $locks];
        });

        // An inline queue may refresh its credentials immediately, so release the connection lock first.
        ($this->reconcile)($property, $rooms, $locks);

        return $count;
    }

    /**
     * @param  list<TtlockLock>  $inventory
     * @return array{list<int>, list<int>}
     */
    private function saveInventory(Property $property, DoorLockConnection $connection, array $inventory): array
    {
        $connection = DoorLockConnection::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($connection->id);
        $existing = DoorLock::query()->where('property_id', $property->id)->get()->keyBy('provider_lock_id');
        $changedLocks = [];
        $changedRooms = [];

        foreach ($inventory as $remote) {
            $lock = $existing->pull($remote->id) ?? new DoorLock([
                'property_id' => $property->id,
                'provider_lock_id' => $remote->id,
            ]);
            $lock->fill([
                'name' => $remote->name,
                'battery_percent' => $remote->batteryPercent,
                'has_gateway' => $remote->hasGateway,
                'available' => true,
            ]);

            if (! $lock->isDirty()) {
                continue;
            }
            if ($lock->exists && $lock->isDirty(['available', 'has_gateway'])) {
                $changedLocks[] = $lock->id;
                if ($lock->room_id !== null) {
                    $changedRooms[] = $lock->room_id;
                }
            }
            $lock->save();
        }

        foreach ($existing as $lock) {
            if (! $lock->available) {
                continue;
            }
            $lock->update(['available' => false]);
            $changedLocks[] = $lock->id;
        }

        $connection->update(['last_synced_at' => now()]);
        activity()->performedOn($connection)->event('door-locks.synced')
            ->withProperties(['lock_count' => count($inventory)])
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })->log('TTLock inventory synced');

        return [$connection->enabled ? $changedRooms : [], $changedLocks];
    }
}
