<?php

declare(strict_types=1);

namespace App\Models\Commissions;

use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\CommissionService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $property_id
 * @property int|null $reservation_id
 * @property CommissionEntryType $type
 * @property CommissionService|null $service
 * @property string|null $base_amount
 * @property string|null $rate
 * @property string $amount
 * @property int|null $gateway_payment_id
 * @property int|null $gateway_refund_id
 * @property int|null $reverses_entry_id
 * @property string|null $reason
 */
#[Fillable([
    'property_id', 'reservation_id', 'type', 'service', 'base_amount', 'rate', 'amount', 'business_date', 'due_date',
    'gateway_payment_id', 'gateway_refund_id', 'reverses_entry_id', 'idempotency_key', 'reason', 'created_by',
])]
final class CommissionEntry extends Model
{
    public const ?string UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => CommissionEntryType::class,
            'service' => CommissionService::class,
            'base_amount' => 'decimal:2',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
            'business_date' => 'immutable_date',
            'due_date' => 'immutable_date',
        ];
    }
}
