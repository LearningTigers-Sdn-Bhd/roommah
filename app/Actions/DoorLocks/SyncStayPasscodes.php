<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Enums\DoorLocks\PasscodeStatus;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Reservations\ReservationUnit;
use App\Services\DoorLocks\DesiredStayPasscode;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SyncStayPasscodes
{
    public function __construct(
        private DesiredStayPasscode $desired,
        private RecordPasscodeState $record,
        private WorkStayPasscode $work,
    ) {}

    /** Returns whether the worker should continue or retry. */
    public function __invoke(int $propertyId, int $unitId, bool $force = false, bool $maintenance = false): bool
    {
        try {
            return Cache::lock("door-locks:stay:{$propertyId}:{$unitId}", 460)->block(5, fn (): bool => $this->reconcile($propertyId, $unitId, $force, $maintenance));
        } catch (LockTimeoutException) {
            return true;
        }
    }

    private function reconcile(int $propertyId, int $unitId, bool $force, bool $maintenance): bool
    {
        $claim = DB::transaction(fn (): ?array => $this->claim($propertyId, $unitId, $force, $maintenance));
        if ($claim === null) {
            return false;
        }

        [$pin, $connection] = $claim;
        if (! ($this->work)($pin, $connection)) {
            return $pin->retryable;
        }

        // A desk move or checkout can commit while the gateway call runs. Read state again before finishing.
        $next = DB::transaction(fn (): ?array => $this->claim($propertyId, $unitId, false));
        if ($next === null) {
            return false;
        }

        [$pin, $connection] = $next;
        if (! ($this->work)($pin, $connection)) {
            return $pin->retryable;
        }

        return DB::transaction(fn (): bool => $this->claim($propertyId, $unitId, false) !== null);
    }

    /** @return array{DoorPasscode, DoorLockConnection}|null */
    private function claim(int $propertyId, int $unitId, bool $force, bool $maintenance = false): ?array
    {
        $unit = ReservationUnit::query()->where('property_id', $propertyId)->lockForUpdate()->find($unitId);
        if ($unit === null) {
            return null;
        }

        $connection = DoorLockConnection::query()->where('property_id', $propertyId)->lockForUpdate()->first();
        if ($connection === null) {
            return null;
        }

        $pin = DoorPasscode::query()->where('property_id', $propertyId)->where('reservation_unit_id', $unitId)
            ->whereIn('status', PasscodeStatus::unresolved())->lockForUpdate()->first();
        if ($pin !== null && $pin->valid_until->lte(now())) {
            ($this->record)($pin, PasscodeStatus::Expired);
            $pin = null;
        }

        if ($pin === null) {
            return $this->prepare($unit, $connection);
        }

        $target = $this->desired->for($unit, $connection);
        if (in_array($pin->status, [PasscodeStatus::Revoking, PasscodeStatus::RevocationFailed], true) || ! $target?->matches($pin)) {
            if ($pin->status === PasscodeStatus::RevocationFailed && ! $force && ($maintenance || ! $pin->retryable)) {
                return null;
            }
            if ($pin->status !== PasscodeStatus::RevocationFailed) {
                ($this->record)($pin, PasscodeStatus::Revoking);
            }

            return [$pin, $connection];
        }

        return $pin->status === PasscodeStatus::Pending
            || ($pin->status === PasscodeStatus::Failed && ($force || (! $maintenance && $pin->retryable))) ? [$pin, $connection] : null;
    }

    /** @return array{DoorPasscode, DoorLockConnection}|null */
    private function prepare(ReservationUnit $unit, DoorLockConnection $connection): ?array
    {
        $target = $this->desired->for($unit, $connection);
        if ($target === null) {
            return null;
        }

        $pin = DoorPasscode::query()->create([
            'property_id' => $unit->property_id,
            'door_lock_id' => $target->lock->id,
            'reservation_unit_id' => $unit->id,
            'status' => PasscodeStatus::Pending,
            'checked_in_at' => $target->checkedInAt,
            'valid_from' => $target->startsAt,
            'valid_until' => $target->endsAt,
            'code' => $this->randomPin(),
            'idempotency_key' => (string) Str::uuid(),
        ]);

        return [$pin, $connection];
    }

    private function randomPin(): string
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (preg_match('/^(\d)\1{5}$/D', $code) || str_contains('0123456789', $code) || str_contains('9876543210', $code));

        return $code;
    }
}
