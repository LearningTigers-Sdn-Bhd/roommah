<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Models\Catalogues\TransactionCode;
use App\Services\Catalogues\TaxCalculationResult;
use Brick\Money\Money;

/**
 * One charge line in a quoted night with its discount children and calculated taxes.
 */
final readonly class QuotedCharge
{
    /**
     * @param  list<QuotedDiscount>  $discounts
     */
    public function __construct(
        public string $key,
        public TransactionCode $code,
        public string $description,
        public Money $unitAmount,
        public Money $lineAmount,
        public array $discounts,
        public TaxCalculationResult $tax,
        public ?TransactionCode $follows = null,
    ) {}
}
