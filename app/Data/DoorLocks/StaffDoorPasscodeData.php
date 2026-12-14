<?php

declare(strict_types=1);

namespace App\Data\DoorLocks;

use App\Models\DoorLocks\DoorPasscode;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StaffDoorPasscodeData extends Data
{
    /** @param 'pending'|'active'|'failed'|'revoking'|'revocation_failed'|'revoked'|'expired' $status */
    public function __construct(
        public int $id,
        public int $doorLockId,
        public int $reservationId,
        public int $reservationUnitId,
        public string $status,
        public ?string $failure,
        public string $validFrom,
        public string $validUntil,
    ) {}

    public static function fromModel(DoorPasscode $pin, int $reservationId): self
    {
        return new self(
            id: $pin->id,
            doorLockId: $pin->door_lock_id,
            reservationId: $reservationId,
            reservationUnitId: $pin->reservation_unit_id,
            status: $pin->status->value,
            failure: $pin->failure,
            validFrom: $pin->valid_from->toIso8601String(),
            validUntil: $pin->valid_until->toIso8601String(),
        );
    }
}
