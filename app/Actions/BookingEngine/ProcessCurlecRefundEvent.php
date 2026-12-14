<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Actions\Payments\AlertOnlinePaymentProblem;
use App\Actions\Payments\AlertOnlineRefundProblem;
use App\Actions\Payments\CompleteOnlineRefund;
use App\Actions\Payments\FailOnlineRefund;
use App\Models\Payments\GatewayEvent;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use Brick\Money\Money;

/**
 * The refund half of a Curlec webhook: a processed refund posts its folio lines once, a failed one alerts finance, and a
 * refund made outside the app is reported so staff can record it by hand.
 */
final class ProcessCurlecRefundEvent
{
    public function __construct(
        private AlertOnlinePaymentProblem $alert,
        private AlertOnlineRefundProblem $alertRefund,
        private CompleteOnlineRefund $completeOnlineRefund,
        private FailOnlineRefund $failOnlineRefund,
    ) {}

    /**
     * Curlec gave the money back. A refund with no row on one of our payments was made outside the app, so finance is told
     * to record it. Auto-refunds of uncaptured payments never have a row.
     */
    public function processed(GatewayEvent $event, bool $isFirstAttempt): bool
    {
        $entity = data_get($event->payload, 'payload.refund.entity');
        $curlecRefundId = data_get($entity, 'id');
        $refund = $this->refund($event);

        if ($refund === null) {
            $this->alertIfMadeOutsideApp($event);

            return true;
        }

        if (! is_string($curlecRefundId) || $curlecRefundId === '') {
            return true;
        }

        $currency = $refund->property->settings->currency;

        if (data_get($entity, 'amount') !== Money::of($refund->amount, $currency)->getMinorAmount()->toInt()
            || ! is_string(data_get($entity, 'currency'))
            || mb_strtoupper((string) data_get($entity, 'currency')) !== mb_strtoupper($currency)) {
            ($this->alertRefund)($refund, __('Curlec reported a different refund amount or currency. Nothing was posted.'));

            return true;
        }

        $refusal = ($this->completeOnlineRefund)($refund, $curlecRefundId, is_array($entity) ? $entity : null);

        if ($refusal === null) {
            return true;
        }

        if ($isFirstAttempt) {
            ($this->alertRefund)($refund, __('Curlec refunded :amount but the folio refused the line (:code). It will be tried again.', ['amount' => $refund->amount, 'code' => $refusal]));
        }

        return false;
    }

    public function failed(GatewayEvent $event): bool
    {
        $refund = $this->refund($event);

        if ($refund !== null) {
            $entity = data_get($event->payload, 'payload.refund.entity');
            $reason = data_get($event->payload, 'payload.payment.entity.error_description');

            ($this->failOnlineRefund)($refund, is_string($reason) && $reason !== '' ? $reason : __('Curlec could not process the refund.'), is_array($entity) ? $entity : null);
        }

        return true;
    }

    /**
     * The row of a refund event: by Curlec's ID, or by our ID in the notes when the webhook beat the answer to our request.
     */
    private function refund(GatewayEvent $event): ?GatewayRefund
    {
        $entity = data_get($event->payload, 'payload.refund.entity');
        $curlecRefundId = data_get($entity, 'id');
        $paymentId = data_get($entity, 'payment_id');

        if (! is_string($paymentId) || $paymentId === '') {
            return null;
        }

        $refunds = GatewayRefund::query()->with('property.settings')
            ->whereRelation('gatewayPayment', 'mode', $event->mode->value)
            ->whereRelation('gatewayPayment', 'gateway_account', $event->gateway_account)
            ->whereRelation('gatewayPayment', 'gateway_payment_id', $paymentId);

        if (is_string($curlecRefundId) && $curlecRefundId !== '') {
            $refund = $refunds->clone()->where('gateway_refund_id', $curlecRefundId)->first();

            if ($refund !== null) {
                return $refund;
            }
        }

        $ourId = data_get($entity, 'notes.refund');

        return data_get($entity, 'notes.app') === 'roommah' && is_string($ourId) && ctype_digit($ourId)
            ? $refunds
                ->whereKey((int) $ourId)
                ->whereNull('gateway_refund_id')
                ->first()
            : null;
    }

    private function alertIfMadeOutsideApp(GatewayEvent $event): void
    {
        $entity = data_get($event->payload, 'payload.refund.entity');
        $paymentId = data_get($entity, 'payment_id');

        if (data_get($event->payload, 'payload.payment.entity.captured') !== true
            || data_get($entity, 'notes.app') === 'roommah'
            || ! is_string($paymentId)) {
            return;
        }

        $payment = GatewayPayment::query()
            ->where('gateway_payment_id', $paymentId)
            ->where('gateway_account', $event->gateway_account)
            ->where('mode', $event->mode->value)
            ->first();

        if ($payment !== null) {
            ($this->alert)($payment, __('A refund was made outside the app (:refund). Record it on the manual folio, with the refund ID as its reference.', ['refund' => (string) data_get($entity, 'id')]));
        }
    }
}
