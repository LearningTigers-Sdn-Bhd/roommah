<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Http\Controllers\Controller;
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
    public function __invoke(Request $request, string $token, BookingPaymentReturn $paymentReturn): RedirectResponse
    {
        return redirect()->away($paymentReturn->destination(
            $token,
            $request->input('razorpay_order_id'),
            $request->input('razorpay_payment_id'),
            $request->input('razorpay_signature'),
        ), 303);
    }
}
