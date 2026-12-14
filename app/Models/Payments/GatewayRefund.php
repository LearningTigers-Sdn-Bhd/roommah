<?php

declare(strict_types=1);

namespace App\Models\Payments;

use App\Enums\Payments\GatewayRefundStatus;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Payments\GatewayRefundFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One refund asked of Curlec. Its parts name the `payments` rows it gives back, and the folio lines are posted only when
 * Curlec confirms it.
 *
 * @property int $id
 * @property int $property_id
 * @property int $gateway_payment_id
 * @property string|null $gateway_refund_id
 * @property string $idempotency_key
 * @property string $amount
 * @property GatewayRefundStatus $status
 * @property int $attempts
 * @property string|null $reason
 * @property string|null $failure_reason
 * @property int|null $requested_by
 * @property array<string, mixed>|null $gateway_payload
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'property_id', 'gateway_payment_id', 'gateway_refund_id', 'idempotency_key', 'amount', 'status', 'attempts', 'reason',
    'failure_reason', 'requested_by', 'gateway_payload',
])]
final class GatewayRefund extends Model
{
    /** @use HasFactory<GatewayRefundFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => GatewayRefundStatus::class,
            'attempts' => 'integer',
            'gateway_payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<GatewayPayment, $this>
     */
    public function gatewayPayment(): BelongsTo
    {
        return $this->belongsTo(GatewayPayment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return HasMany<GatewayRefundPart, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(GatewayRefundPart::class);
    }
}
