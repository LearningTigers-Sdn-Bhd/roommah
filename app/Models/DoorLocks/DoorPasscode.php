<?php

declare(strict_types=1);

namespace App\Models\DoorLocks;

use App\Enums\DoorLocks\PasscodeStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $property_id
 * @property int $door_lock_id
 * @property int $reservation_unit_id
 * @property PasscodeStatus $status
 * @property string|null $code
 * @property int|null $provider_passcode_id
 * @property CarbonImmutable $checked_in_at
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable $valid_until
 * @property string|null $failure
 * @property string $idempotency_key
 * @property bool $retryable
 */
#[Fillable(['property_id', 'door_lock_id', 'reservation_unit_id', 'status', 'code', 'provider_passcode_id', 'checked_in_at', 'valid_from', 'valid_until', 'failure', 'idempotency_key', 'retryable'])]
#[Hidden(['code', 'provider_passcode_id', 'idempotency_key'])]
final class DoorPasscode extends Model
{
    protected function casts(): array
    {
        return [
            'status' => PasscodeStatus::class,
            'code' => 'encrypted',
            'checked_in_at' => 'immutable_datetime',
            'valid_from' => 'immutable_datetime',
            'valid_until' => 'immutable_datetime',
            'retryable' => 'boolean',
        ];
    }
}
