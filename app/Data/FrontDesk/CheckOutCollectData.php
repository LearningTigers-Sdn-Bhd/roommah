<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;

final class CheckOutCollectData extends Data
{
    public function __construct(
        public int $paymentMethodId,
        public string $amount,
        public ?string $reference,
        public string $idempotencyKey,
    ) {}
}
