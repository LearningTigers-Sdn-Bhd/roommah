<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;

final class WalkInCollectData extends Data
{
    public function __construct(
        public bool $roomCharges,
        public bool $deposit,
        public int $paymentMethodId,
        public ?string $reference,
        public string $expectedTotal,
    ) {}
}
