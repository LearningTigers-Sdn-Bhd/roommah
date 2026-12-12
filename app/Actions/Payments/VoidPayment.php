<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\Payments\Payment;
use App\Models\User;

/**
 * Same-business-day full refund of an unrefunded payment to its original method.
 */
final class VoidPayment
{
    public function __construct(private RefundPayment $refundPayment) {}

    public function __invoke(User $actor, Payment $payment, string $idempotencyKey, ?string $notes = null): PaymentResult
    {
        return ($this->refundPayment)(
            actor: $actor,
            payment: $payment,
            amount: (string) $payment->amount,
            reference: null,
            idempotencyKey: $idempotencyKey,
            void: true,
            notes: $notes,
        );
    }
}
