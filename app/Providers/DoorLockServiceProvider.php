<?php

declare(strict_types=1);

namespace App\Providers;

use App\Integrations\Ttlock\HttpTtlockGateway;
use App\Integrations\Ttlock\TtlockGateway;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Services\DoorLocks\MappedRoomPriority;
use App\Services\FrontDesk\Contracts\RoomAssignmentPriority;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

final class DoorLockServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TtlockGateway::class, HttpTtlockGateway::class);
        $this->app->bind(RoomAssignmentPriority::class, MappedRoomPriority::class);
    }

    public function boot(): void
    {
        Relation::morphMap([
            'door_lock_connection' => DoorLockConnection::class,
            'door_lock' => DoorLock::class,
            'door_passcode' => DoorPasscode::class,
        ]);
    }
}
