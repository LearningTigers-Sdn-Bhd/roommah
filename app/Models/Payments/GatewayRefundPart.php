<?php

declare(strict_types=1);

namespace App\Models\Payments;

use Carbon\CarbonImmutable;
use Database\Factories\Payments\GatewayRefundPartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The share of one `payments` row in a Curlec refund, so a group booking pays one Curlec fee.
 *
 * @property int $id
 * @property int $gateway_refund_id
 * @property int $payment_id
 * @property string $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['gateway_refund_id', 'payment_id', 'amount'])]
final class GatewayRefundPart extends Model
{
    /** @use HasFactory<GatewayRefundPartFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<GatewayRefund, $this>
     */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(GatewayRefund::class, 'gateway_refund_id');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
