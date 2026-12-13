<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Pooled single-payment details for checking out multiple rooms with one payment.
 */
final readonly class OnePaymentData
{
    public function __construct(
        public int $payerUnitId,
        public int $paymentMethodId,
        public string $amount,
        public ?string $reference,
        public ?string $notes,
        public string $idempotencyKey,
    ) {}
}
