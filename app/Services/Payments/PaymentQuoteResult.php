<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Actions\Payments\PaymentResult;
use App\Services\Catalogues\TaxCalculationResult;
use Brick\Money\Money;

/**
 * Calculated payment breakdown: amount paid on bill, surcharge, tax on surcharge, and total collected.
 */
final readonly class PaymentQuoteResult
{
    private function __construct(
        public ?Money $amount,
        public ?Money $surcharge,
        public ?TaxCalculationResult $tax,
        public ?Money $total,
        public ?string $refusal,
    ) {}

    public static function quoted(Money $amount, Money $surcharge, ?TaxCalculationResult $tax): self
    {
        $surchargeGross = $tax !== null && $tax->grossAmount !== null ? $tax->grossAmount : $surcharge;

        $total = $amount->plus($surchargeGross);

        return $total->getAmount()->isGreaterThan('9999999999.99')
            ? self::refused(PaymentResult::REFUSAL_AMOUNT_INVALID)
            : new self($amount, $surcharge, $tax, $total, null);
    }

    public static function refused(string $refusal): self
    {
        return new self(null, null, null, null, $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $surchargeTax = $this->tax !== null && $this->tax->grossAmount !== null && $this->tax->netAmount !== null
            ? (string) $this->tax->grossAmount->minus($this->tax->netAmount)->getAmount()
            : '0.00';

        return [
            'amount' => $this->amount !== null ? (string) $this->amount->getAmount() : null,
            'surcharge' => $this->surcharge !== null ? (string) $this->surcharge->getAmount() : null,
            'surcharge_tax' => $surchargeTax,
            'total' => $this->total !== null ? (string) $this->total->getAmount() : null,
            'refusal' => $this->refusal,
        ];
    }
}
