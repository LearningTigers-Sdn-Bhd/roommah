<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\Catalogues\PaymentMethodType;
use App\Models\Payments\Payment;
use App\Models\User;

/**
 * Dispatches staff refunds by payment method type. Online refunds are deferred to Curlec (Phase 16).
 */
final class RefundHeldPayment
{
    public function __construct(private RefundPayment $refundPayment) {}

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

        if ($payment->paymentMethod->type === PaymentMethodType::Online) {
            return PaymentResult::refused(PaymentResult::REFUSAL_ONLINE_REFUND_ONLY);
        }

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
}
