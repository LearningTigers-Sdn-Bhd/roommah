<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Enums\DoorLocks\PasscodeStatus;
use App\Integrations\Ttlock\TtlockFailure;
use App\Integrations\Ttlock\TtlockGateway;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Reservations\ReservationUnit;
use App\Services\DoorLocks\DesiredStayPasscode;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class WorkStayPasscode
{
    public function __construct(
        private TtlockGateway $gateway,
        private DoorLockAccessToken $accessToken,
        private RecordPasscodeState $record,
        private DesiredStayPasscode $desired,
    ) {}

    public function __invoke(#[\SensitiveParameter] DoorPasscode $pin, #[\SensitiveParameter] DoorLockConnection $connection): bool
    {
        $lock = DoorLock::query()->where('property_id', $pin->property_id)->findOrFail($pin->door_lock_id);
        $removal = in_array($pin->status, [PasscodeStatus::Revoking, PasscodeStatus::RevocationFailed], true);

        try {
            Cache::lock('door-locks:gateway:'.$lock->id, 440)->block(5, fn () => $this->apply($pin, $connection, $lock, $removal));

            return true;
        } catch (LockTimeoutException) {
            $failure = new TtlockFailure(__('The door lock is busy. Try again shortly.'), true);
        } catch (TtlockFailure $failure) {
            if (! $removal && $failure->duplicate) {
                $failure = new TtlockFailure($failure->getMessage(), true);
            }
        }

        DB::transaction(fn () => ($this->record)(
            $pin,
            $removal ? PasscodeStatus::RevocationFailed : PasscodeStatus::Failed,
            $failure,
        ));

        return false;
    }

    private function apply(#[\SensitiveParameter] DoorPasscode $pin, #[\SensitiveParameter] DoorLockConnection $connection, DoorLock $lock, bool $removal): void
    {
        $code = $pin->code;
        if ($code === null) {
            throw new \LogicException('Unresolved door credential has no PIN.');
        }

        $token = ($this->accessToken)($connection);
        $label = 'Roommah '.$pin->idempotency_key;
        $remoteId = $pin->provider_passcode_id ?? $this->gateway->findPasscode($token, $lock->provider_lock_id, $code, $label);

        if ($removal) {
            if ($remoteId !== null) {
                $this->gateway->revoke($token, $lock->provider_lock_id, $remoteId);
            }
            DB::transaction(fn () => ($this->record)($pin, PasscodeStatus::Revoked));

            return;
        }

        $remoteId ??= $this->gateway->issue($token, $lock->provider_lock_id, $code, $label, $pin->valid_from, $pin->valid_until);
        $this->finishIssuance($pin, $remoteId);
    }

    private function finishIssuance(DoorPasscode $pin, int $remoteId): void
    {
        DB::transaction(function () use ($pin, $remoteId): void {
            $unit = ReservationUnit::query()->where('property_id', $pin->property_id)->lockForUpdate()->findOrFail($pin->reservation_unit_id);
            $connection = DoorLockConnection::query()->where('property_id', $pin->property_id)->lockForUpdate()->firstOrFail();
            $current = $this->desired->for($unit, $connection)?->matches($pin) ?? false;
            ($this->record)($pin, $current ? PasscodeStatus::Active : PasscodeStatus::Revoking, remoteId: $remoteId);
        });
    }
}
