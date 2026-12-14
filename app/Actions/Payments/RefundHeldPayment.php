<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\Catalogues\PaymentMethodType;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\Payment;
use App\Models\User;

/**
 * Dispatches staff refunds by payment method type. An Online payment is requested from Curlec and posts to the folio
 * only when Curlec confirms; all other methods post immediately via `RefundPayment`.
 */
final class RefundHeldPayment
{
    public function __construct(
        private RefundPayment $refundPayment,
        private RequestOnlineRefund $requestOnlineRefund,
    ) {}

    public function __invoke(
        User $actor,
        Payment $payment,
        string $amount,
        ?string $reference,
        string $idempotencyKey,
        ?int $methodId = null,
        ?string $reason = null,
        ?string $notes = null,
    ): PaymentResult {
        $payment->loadMissing('paymentMethod');

        if ($payment->paymentMethod->type !== PaymentMethodType::Online) {
            return ($this->refundPayment)(
                actor: $actor,
                payment: $payment,
                amount: $amount,
                reference: $reference,
                idempotencyKey: $idempotencyKey,
                methodId: $methodId,
                reason: $reason,
                notes: $notes,
            );
        }

        if ($methodId !== null && $methodId !== $payment->payment_method_id) {
            return PaymentResult::refused(PaymentResult::REFUSAL_ONLINE_REFUND_ONLY);
        }

        $gatewayPayment = GatewayPayment::query()
            ->where('property_id', $payment->property_id)
            ->where('gateway_payment_id', $payment->reference)
            ->first();

        if ($gatewayPayment === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }

        $result = ($this->requestOnlineRefund)(
            actor: $actor,
            gatewayPayment: $gatewayPayment,
            parts: [['payment' => $payment, 'amount' => $amount]],
            amount: $amount,
            idempotencyKey: $idempotencyKey,
            reason: $reason,
        );

        return $result->isRefused()
            ? PaymentResult::refused((string) $result->refusal)
            : PaymentResult::requested();
    }
}
