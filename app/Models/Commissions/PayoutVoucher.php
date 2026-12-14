<?php

declare(strict_types=1);

namespace App\Models\Commissions;

use App\Enums\Commissions\PayoutVoucherStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $property_id
 * @property string $amount
 * @property PayoutVoucherStatus $status
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property CarbonImmutable $due_on
 * @property CarbonImmutable|null $paid_on
 * @property string|null $paid_reference
 * @property array<string, mixed>|null $snapshot
 */
#[Fillable([
    'property_id', 'number', 'period_start', 'period_end', 'due_on', 'amount', 'status', 'snapshot',
    'approved_by', 'approved_at', 'paid_by', 'paid_on', 'paid_reference',
])]
final class PayoutVoucher extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'due_on' => 'immutable_date',
            'amount' => 'decimal:2',
            'status' => PayoutVoucherStatus::class,
            'snapshot' => 'array',
            'approved_at' => 'immutable_datetime',
            'paid_on' => 'immutable_date',
        ];
    }
}
