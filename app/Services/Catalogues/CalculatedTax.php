<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use Brick\Money\Money;

final readonly class CalculatedTax
{
    public function __construct(
        public int $taxId,
        public int $transactionCodeId,
        public string $name,
        public Money $amount,
        public bool $inclusive,
    ) {}
}
