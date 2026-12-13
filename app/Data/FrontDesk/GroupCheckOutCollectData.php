<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Payment collection details submitted for a single room in group check-out.
 */
final readonly class GroupCheckOutCollectData
{
    public function __construct(
        public int $paymentMethodId,
        public string $amount,
        public ?string $reference,
        public ?string $notes,
        public string $idempotencyKey,
    ) {}
}
