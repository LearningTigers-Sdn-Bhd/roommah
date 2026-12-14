<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Http\Controllers\Controller;
use App\Integrations\Curlec\CurlecGateway;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayPayment;
use App\Services\BookingEngine\BookingPaymentReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Send the guest back from Curlec's checkout to the page that shows the hold: the microsite, or the approved return
 * address the payment named. It writes nothing, because only the webhook creates a booking. A failed payment or a bad
 * signature returns with `payment=failed`; the guest can retry while the hold is open.
 */
final class CurlecReturnController extends Controller
{
    public function __invoke(Request $request, string $token, CurlecGateway $gateway, BookingPaymentReturn $paymentReturn): RedirectResponse
    {
        $hold = BookingHold::query()->with('property')->where('token', $token)->firstOrFail();
        $payment = GatewayPayment::query()->where('property_id', $hold->property_id)->where('booking_hold_id', $hold->id)->first();
        $orderId = $request->input('razorpay_order_id');
        $paymentId = $request->input('razorpay_payment_id');
        $signature = $request->input('razorpay_signature');
        $isPaid = $payment !== null && $payment->order_id === $orderId
            && $payment->gateway_account === $gateway->account()
            && is_string($paymentId) && $paymentId !== '' && is_string($signature)
            && $gateway->verifySignature($payment->mode, $payment->order_id, $paymentId, $signature);

        return redirect()->away($paymentReturn->url($hold, $payment, $isPaid), 303);
    }
}
