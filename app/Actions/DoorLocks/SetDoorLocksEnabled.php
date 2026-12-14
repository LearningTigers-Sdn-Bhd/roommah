<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Enums\DoorLocks\PasscodeStatus;
use App\Exceptions\ActionRefused;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class SetDoorLocksEnabled
{
    public function __construct(private QueueStaffDoorLockReconciliation $reconcile) {}

    public function __invoke(Property $property, bool $enabled): void
    {
        DB::transaction(function () use ($property, $enabled): void {
            $connection = DoorLockConnection::query()->where('property_id', $property->id)->lockForUpdate()->first();
            if ($connection === null) {
                if ($enabled) {
                    throw ActionRefused::because(__('Connect your TTLock account first.'));
                }

                return;
            }

            if ($enabled && ! $connection->enabled && DoorPasscode::query()->where('property_id', $property->id)
                ->whereIn('status', PasscodeStatus::unresolved())->exists()) {
                throw ActionRefused::because(__('Resolve outstanding door PINs before enabling automatic door access.'));
            }

            if ($connection->enabled !== $enabled) {
                $connection->update(['enabled' => $enabled]);
                activity()->performedOn($connection)->event('door-locks.automation-changed')
                    ->withProperties(['enabled' => $enabled])
                    ->tap(static function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })->log('Automatic door access setting changed');
            }

            if (! $enabled) {
                ($this->reconcile)($property, [], null);

                return;
            }

            $rooms = array_values(DoorLock::query()->where('property_id', $property->id)->where('available', true)
                ->whereNotNull('room_id')->pluck('room_id')->map(static fn (mixed $id): int => (int) $id)->all());
            ($this->reconcile)($property, $rooms);
        });
    }
}
