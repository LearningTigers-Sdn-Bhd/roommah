<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use Brick\Money\Money;

final readonly class TaxCalculationResult
{
    /**
     * @param  list<CalculatedTax>  $taxes
     */
    private function __construct(
        public ?Money $netAmount,
        public array $taxes,
        public ?Money $grossAmount,
        public ?string $refusalReason,
    ) {}

    /**
     * @param  list<CalculatedTax>  $taxes
     */
    public static function calculated(Money $netAmount, array $taxes, Money $grossAmount): self
    {
        return new self($netAmount, $taxes, $grossAmount, null);
    }

    public static function refused(string $reason): self
    {
        return new self(null, [], null, $reason);
    }

    public function isCalculated(): bool
    {
        return $this->refusalReason === null;
    }
}
