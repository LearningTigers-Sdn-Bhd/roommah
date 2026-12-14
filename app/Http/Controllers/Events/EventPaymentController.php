<?php

declare(strict_types=1);

namespace App\Http\Controllers\Events;

use App\Actions\Events\RecordEventPayment;
use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RefundFolioCredit;
use App\Actions\Payments\RefundHeldPayment;
use App\Actions\Payments\VoidPayment;
use App\Data\Payments\NewPaymentData;
use App\Enums\Payments\PaymentPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\QuotePaymentRequest;
use App\Http\Requests\Payments\RefundCreditRequest;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Requests\Payments\StoreRefundRequest;
use App\Http\Requests\Payments\VoidPaymentRequest;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Payments\AvailablePaymentMethod;
use App\Services\Payments\PaymentQuote;
use App\Services\Payments\PaymentReceiptBuilder;
use App\Services\Payments\PaymentRefusals;
use App\Support\SafePdfFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Payment quote, payment, refund, void, folio credit refund and receipt on an event folio.
 */
final class EventPaymentController extends Controller
{
    public function quote(
        QuotePaymentRequest $request,
        Property $property,
        Event $event,
        AvailablePaymentMethod $availableMethod,
        PaymentQuote $paymentQuote,
        PaymentRefusals $refusals,
    ): JsonResponse {
        $validated = $request->validated();
        $method = $availableMethod->findFor($property, (int) $validated['payment_method_id'], allowOtaCollected: true);

        if ($method === null) {
            return response()->json(['error' => $refusals->message(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE), 'refusal' => PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE], 422);
        }

        $event->loadMissing('payerGuest');
        $quote = $paymentQuote->quoteFor($property, $event->payerGuest?->nationality_code, $method, (string) $validated['amount']);

        if ($quote->isRefused()) {
            return response()->json(['error' => $refusals->message((string) $quote->refusal), 'refusal' => $quote->refusal], 422);
        }

        return response()->json(['quote' => $quote->toArray()]);
    }

    public function store(
        StorePaymentRequest $request,
        Property $property,
        Event $event,
        Folio $folio,
        RecordEventPayment $recordPayment,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $recordPayment($user, $event, $folio, new NewPaymentData(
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

        return back()->with('status', __('Payment recorded.'));
    }

    public function refund(
        StoreRefundRequest $request,
        Property $property,
        Event $event,
        Folio $folio,
        Payment $payment,
        RefundHeldPayment $refundHeldPayment,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        abort_unless($payment->folio_id === $folio->id, 404);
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

        return back()->with('status', $result->requested
            ? __('Refund sent to Curlec. It posts on the folio when Curlec confirms it.')
            : __('Refund recorded.'));
    }

    public function void(
        VoidPaymentRequest $request,
        Property $property,
        Event $event,
        Folio $folio,
        Payment $payment,
        VoidPayment $voidPayment,
        PaymentRefusals $refusals,
    ): RedirectResponse {
        abort_unless($payment->folio_id === $folio->id, 404);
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
        Event $event,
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

        return back()->with('status', $result->requested
            ? __('Refund sent to Curlec. It posts on the folio when Curlec confirms it.')
            : __('Folio credit refunded.'));
    }

    public function receipt(Property $property, Event $event, Folio $folio, Payment $payment, PaymentReceiptBuilder $receiptBuilder, SafePdfFactory $pdf): Response
    {
        abort_if($payment->folio_id !== $folio->id || $payment->refund_of_id !== null || $payment->receipt_number === null, 404);

        $filename = 'receipt-'.preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $payment->receipt_number).'.pdf';

        return $pdf->fromView('pdf.payment-receipt', $receiptBuilder->build($property, $payment))->stream($filename);
    }
}
