<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Enums\Payments\PaymentMode;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayPayment;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the client needs to open Curlec's checkout. No secret is included.
 */
final class BookingHoldPaymentResource extends JsonResource
{
    public function __construct(GatewayPayment $resource, private readonly string $keyId)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var GatewayPayment $payment */
        $payment = $this->resource;
        /** @var BookingHold $hold */
        $hold = $payment->hold;
        $currency = $hold->property->settings->currency;

        return [
            'key_id' => $this->keyId,
            'order_id' => $payment->order_id,
            'amount' => Money::of((string) $payment->amount, $currency)->getMinorAmount()->toInt(),
            'currency' => $currency,
            'callback_url' => route('webhooks.curlec.return', ['token' => $hold->token]),
            'timeout' => max(0, (int) now()->diffInSeconds($hold->expires_at, false)),
            'test_mode' => $payment->mode === PaymentMode::Test,
        ];
    }
}
