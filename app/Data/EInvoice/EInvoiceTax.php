<?php

declare(strict_types=1);

namespace App\Data\EInvoice;

use Brick\Math\BigDecimal;

/** One tax on a line: LHDN type code, the rate when it is a percentage, the taxed base and the tax. */
final readonly class EInvoiceTax
{
    public function __construct(
        public string $typeCode,
        public ?BigDecimal $percent,
        public BigDecimal $taxable,
        public BigDecimal $amount,
    ) {}
}
