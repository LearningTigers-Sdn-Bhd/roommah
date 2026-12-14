<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Integrations\Curlec\CurlecGateway;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayPayment;

/**
 * Where a guest goes after Curlec's checkout: the return address the payment named, for an API only website, or the
 * microsite's page for the hold. The token is long and random, and the page reads the hold's status from the API.
 */
final class BookingPaymentReturn
{
    public function __construct(private CurlecGateway $gateway) {}

    public function destination(string $token, mixed $orderId, mixed $paymentId, mixed $signature): string
    {
        $hold = BookingHold::query()->with('property')->where('token', $token)->firstOrFail();
        $payment = GatewayPayment::query()->where('property_id', $hold->property_id)->where('booking_hold_id', $hold->id)->first();
        $isPaid = $payment !== null && $payment->order_id === $orderId
            && $payment->gateway_account === $this->gateway->account()
            && is_string($paymentId) && $paymentId !== '' && is_string($signature)
            && $this->gateway->verifySignature($payment->mode, $payment->order_id, $paymentId, $signature);

        return $this->url($hold, $payment, $isPaid);
    }

    private function url(BookingHold $hold, ?GatewayPayment $payment, bool $isPaid): string
    {
        $status = $isPaid ? 'confirming' : 'failed';

        if ($payment?->return_url !== null) {
            $separator = str_contains($payment->return_url, '?') ? '&' : '?';

            return $payment->return_url.$separator.http_build_query(['hold' => $hold->token, 'payment' => $status]);
        }

        $base = rtrim((string) config('booking.site_url'), '/');

        return $base.'/'.$hold->property->slug.'/book/'.$hold->token.'?payment='.$status;
    }
}
