<?php

declare(strict_types=1);

namespace App\Data\DoorLocks;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StaffDoorLockSettingsData extends Data
{
    /**
     * @param  array{username: string, enabled: bool, lastSyncedAt: string|null}|null  $connection
     * @param  list<array{id: int, roomId: int|null, name: string, batteryPercent: int|null, hasGateway: bool, available: bool}>  $locks
     * @param  list<array{id: int, number: string}>  $rooms
     * @param  array{data: list<StaffDoorPasscodeData>, currentPage: int, lastPage: int, total: int}  $passcodes
     */
    public function __construct(
        public ?array $connection,
        public array $locks,
        public array $rooms,
        public array $passcodes,
    ) {}
}
