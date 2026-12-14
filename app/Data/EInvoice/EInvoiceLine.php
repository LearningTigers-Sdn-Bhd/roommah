<?php

declare(strict_types=1);

namespace App\Data\EInvoice;

use Brick\Math\BigDecimal;

/**
 * One reported line: a charge or adjustment before tax, with its taxes. Money stays exact until the JSON is written.
 */
final readonly class EInvoiceLine
{
    /** @param  list<EInvoiceTax>  $taxes */
    public function __construct(
        public string $description,
        public BigDecimal $amount,
        public array $taxes,
    ) {}

    public function tax(): BigDecimal
    {
        return array_reduce($this->taxes, fn (BigDecimal $sum, EInvoiceTax $tax): BigDecimal => $sum->plus($tax->amount), BigDecimal::zero());
    }
}
