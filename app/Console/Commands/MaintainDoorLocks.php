<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DoorLocks\PasscodeStatus;
use App\Enums\Reservations\UnitStatus;
use App\Jobs\DoorLocks\SyncStayPasscodesJob;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Reservations\ReservationUnit;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;

final class MaintainDoorLocks extends Command
{
    protected $signature = 'door-locks:maintain';

    protected $description = 'Expire door PINs and reconcile credentials affected by scheduled room moves';

    public function handle(): int
    {
        DoorPasscode::query()->whereIn('status', PasscodeStatus::unresolved())
            ->where('valid_until', '<=', now())->eachById(static function (DoorPasscode $pin): void {
                SyncStayPasscodesJob::dispatch($pin->property_id, $pin->reservation_unit_id);
            });

        // A future room move has no event when its night arrives. Only split assignments need this sweep.
        ReservationUnit::query()->where('status', UnitStatus::CheckedIn)
            ->whereIn('property_id', DoorLockConnection::query()->where('enabled', true)->select('property_id'))
            ->whereExists(static function (Builder $nights): void {
                $nights->selectRaw('1')->from('unit_nights')
                    ->whereColumn('unit_nights.reservation_unit_id', 'reservation_units.id')
                    ->groupBy('unit_nights.reservation_unit_id')
                    ->havingRaw('COUNT(DISTINCT (room_id, bed_id)) > 1');
            })
            ->eachById(static function (ReservationUnit $unit): void {
                SyncStayPasscodesJob::dispatch($unit->property_id, $unit->id, maintenance: true);
            });

        return self::SUCCESS;
    }
}
