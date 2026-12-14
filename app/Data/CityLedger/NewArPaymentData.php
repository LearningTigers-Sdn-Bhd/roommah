<?php

declare(strict_types=1);

namespace App\Data\CityLedger;

use Carbon\CarbonImmutable;

final readonly class NewArPaymentData
{
    public function __construct(
        public int $paymentMethodId,
        public string $amount,
        public ?CarbonImmutable $receivedOn,
        public ?string $reference,
        public ?string $notes,
        public string $idempotencyKey,
    ) {}
}
