<?php

declare(strict_types=1);

namespace App\Models\Payments;

use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\PaymentMode;
use App\Enums\Payments\PaymentPurpose;
use App\Models\BookingEngine\BookingHold;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Payments\GatewayPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The Curlec order of a hold, and whether it was paid. A hold has one, so a guest who retries cannot pay two orders. The
 * `payments` row is written only once the money is confirmed, because the ledger is immutable.
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $booking_hold_id
 * @property int|null $reservation_unit_id
 * @property PaymentPurpose|null $stay_payment_purpose
 * @property string|null $stay_currency
 * @property string $gateway_account
 * @property PaymentMode $mode
 * @property string $order_id
 * @property string|null $gateway_payment_id
 * @property string $amount
 * @property GatewayPaymentStatus $status
 * @property string|null $return_url
 * @property array<string, mixed>|null $gateway_payload
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'property_id', 'booking_hold_id', 'gateway_account', 'mode', 'order_id', 'gateway_payment_id', 'amount', 'status',
    'return_url', 'gateway_payload', 'reservation_unit_id', 'stay_payment_purpose', 'stay_currency',
])]
final class GatewayPayment extends Model
{
    /** @use HasFactory<GatewayPaymentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => GatewayPaymentStatus::class,
            'mode' => PaymentMode::class,
            'stay_payment_purpose' => PaymentPurpose::class,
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
     * @return BelongsTo<BookingHold, $this>
     */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(BookingHold::class, 'booking_hold_id');
    }

    /**
     * @return HasMany<GatewayRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(GatewayRefund::class);
    }
}
