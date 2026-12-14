<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundFolioCredit;
use App\Actions\Payments\RefundHeldPayment;
use App\Actions\Payments\RetryOnlineRefund;
use App\Actions\Payments\VoidPayment;
use App\Data\Payments\NewPaymentData;
use App\Enums\Payments\PaymentPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\QuotePaymentRequest;
use App\Http\Requests\Payments\RefundCreditRequest;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Requests\Payments\StoreRefundRequest;
use App\Http\Requests\Payments\VoidPaymentRequest;
use App\Models\Folio\Folio;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Payments\AvailablePaymentMethod;
use App\Services\Payments\PaymentQuote;
use App\Services\Payments\PaymentRefusals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Handles payment quoting, recording, refunding, voiding, and folio credit refunds on a reservation.
 */
final class ReservationPaymentController extends Controller
{
    public function quote(
        QuotePaymentRequest $request,
        Property $property,
        Reservation $reservation,
        AvailablePaymentMethod $availableMethod,
        PaymentQuote $paymentQuote,
        PaymentRefusals $refusals,
    ): JsonResponse {
        $validated = $request->validated();
        $method = $availableMethod->findFor($property, (int) $validated['payment_method_id'], allowOtaCollected: true);

        if ($method === null) {
            return response()->json(['error' => $refusals->message(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE), 'refusal' => PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE], 422);
        }

        $reservation->loadMissing('booker');
        $quote = $paymentQuote->quoteFor($property, $reservation->booker->nationality_code, $method, (string) $validated['amount']);

        if ($quote->isRefused()) {
            return response()->json(['error' => $refusals->message((string) $quote->refusal), 'refusal' => $quote->refusal], 422);
        }

        return response()->json(['quote' => $quote->toArray()]);
    }

    public function storeForFolio(
        StorePaymentRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        RecordPayment $recordPayment,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $recordPayment($user, $reservation, $folio, null, new NewPaymentData(
            paymentMethodId: (int) $validated['payment_method_id'],
            purpose: PaymentPurpose::from((string) $validated['purpose']),
            amount: (string) $validated['amount'],
            reference: $validated['reference'] ?? null,
            idempotencyKey: (string) $validated['idempotency_key'],
            receivedOn: $validated['received_on'] ?? null,
            notes: $validated['notes'] ?? null,
            allowOtaCollected: true,
        ));

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return redirect()->route('reservations.folio', [$property, $reservation, 'folio' => $folio->id])
            ->with('status', __('Payment recorded.'));
    }

    public function storeForUnit(
        StorePaymentRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        RecordPayment $recordPayment,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $recordPayment($user, $reservation, null, $unit, new NewPaymentData(
            paymentMethodId: (int) $validated['payment_method_id'],
            purpose: PaymentPurpose::from((string) $validated['purpose']),
            amount: (string) $validated['amount'],
            reference: $validated['reference'] ?? null,
            idempotencyKey: (string) $validated['idempotency_key'],
            receivedOn: $validated['received_on'] ?? null,
            notes: $validated['notes'] ?? null,
            allowOtaCollected: true,
        ));

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return redirect()->route('reservations.folio', [$property, $reservation, 'folio' => $result->payment?->folio_id])
            ->with('status', __('Payment recorded.'));
    }

    public function refund(
        StoreRefundRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        Payment $payment,
        RefundHeldPayment $refundHeldPayment,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $refundHeldPayment(
            actor: $user,
            payment: $payment,
            amount: (string) $validated['amount'],
            reference: $validated['reference'] ?? null,
            idempotencyKey: (string) $validated['idempotency_key'],
            methodId: isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
            reason: $validated['reason'] ?? null,
            notes: $validated['notes'] ?? null,
        );

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        if ($result->requested) {
            return back()->with('status', __('Refund sent to Curlec. It posts on the folio when Curlec confirms it.'));
        }

        return back()->with('status', __('Refund recorded.'));
    }

    public function void(
        VoidPaymentRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        Payment $payment,
        VoidPayment $voidPayment,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $voidPayment($user, $payment, (string) $validated['idempotency_key'], $validated['notes'] ?? null);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Payment voided.'));
    }

    public function refundCredit(
        RefundCreditRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        RefundFolioCredit $refundFolioCredit,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $refundFolioCredit(
            actor: $user,
            folio: $folio,
            amount: (string) $validated['amount'],
            methodId: isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
            reason: $validated['reason'] ?? null,
            idempotencyKey: (string) $validated['idempotency_key'],
        );

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        if ($result->requested) {
            return back()->with('status', __('Refund sent to Curlec. It posts on the folio when Curlec confirms it.'));
        }

        return back()->with('status', __('Folio credit refunded.'));
    }

    public function retryOnlineRefund(
        Request $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        int $gatewayRefund,
        RetryOnlineRefund $retryOnlineRefund,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $refund = GatewayRefund::query()
            ->where('property_id', $property->id)
            ->whereHas('parts.payment', static fn ($query) => $query
                ->where('property_id', $property->id)
                ->where('folio_id', $folio->id))
            ->findOrFail($gatewayRefund);

        $result = $retryOnlineRefund($user, $refund);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal));
        }

        return back()->with('status', __('Refund of :amount sent to Curlec again.', ['amount' => $refund->amount]));
    }
}
