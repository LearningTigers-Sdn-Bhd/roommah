<?php

declare(strict_types=1);

namespace App\Models\Owners;

use App\Enums\Owners\OwnerPaymentMethod;
use App\Enums\Owners\OwnerPaymentStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Owners\OwnerPaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment entry for an owner's month. Append only: a correction is a new entry. The newest entry is where the
 * payment stands.
 *
 * @property int $id
 * @property int $property_id
 * @property int $unit_owner_id
 * @property CarbonImmutable $month
 * @property OwnerPaymentStatus $status
 * @property string|null $amount
 * @property CarbonImmutable|null $paid_on
 * @property OwnerPaymentMethod|null $method
 * @property string|null $reference
 * @property string|null $note
 * @property array{bank_name: string, account_name: string, account_number: string}|null $bank_snapshot
 * @property int $recorded_by
 * @property CarbonImmutable $created_at
 */
final class OwnerPayment extends Model
{
    /** @use HasFactory<OwnerPaymentFactory> */
    use HasFactory;

    public const ?string UPDATED_AT = null;

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'unit_owner_id' => 'integer',
            'month' => 'immutable_date',
            'status' => OwnerPaymentStatus::class,
            'amount' => 'decimal:2',
            'paid_on' => 'immutable_date',
            'method' => OwnerPaymentMethod::class,
            'bank_snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
