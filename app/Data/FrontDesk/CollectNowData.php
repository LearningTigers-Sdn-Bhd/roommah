<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;

final class CollectNowData extends Data
{
    /**
     * @param  list<int>|null  $taxIds
     * @param  list<int>  $chargeCodeIds
     * @param  list<int>  $masterTaxIds
     */
    public function __construct(
        public bool $taxes,
        public bool $deposit,
        public int $paymentMethodId,
        public ?string $reference,
        public string $idempotencyKey,
        public bool $roomCharges = false,
        public ?array $taxIds = null,
        public array $chargeCodeIds = [],
        public array $masterTaxIds = [],
        public ?string $expectedTotal = null,
    ) {}
}
