<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Brick\Math\BigDecimal;

/**
 * The revenue of one period of the Daily revenue report: one amount for each bucket and one for each tax, by tax code.
 */
final class RevenueBucket
{
    public BigDecimal $accommodation;

    public BigDecimal $dayUse;

    public BigDecimal $fees;

    public BigDecimal $extras;

    public BigDecimal $adjustments;

    public BigDecimal $total;

    /** @var array<string, BigDecimal> */
    public array $taxes = [];

    public function __construct()
    {
        $this->accommodation = BigDecimal::zero();
        $this->dayUse = BigDecimal::zero();
        $this->fees = BigDecimal::zero();
        $this->extras = BigDecimal::zero();
        $this->adjustments = BigDecimal::zero();
        $this->total = BigDecimal::zero();
    }

    public function add(string $bucket, BigDecimal $amount): void
    {
        match ($bucket) {
            'accommodation' => $this->accommodation = $this->accommodation->plus($amount),
            'day_use' => $this->dayUse = $this->dayUse->plus($amount),
            'fees' => $this->fees = $this->fees->plus($amount),
            'extras' => $this->extras = $this->extras->plus($amount),
            'adjustments' => $this->adjustments = $this->adjustments->plus($amount),
            default => null,
        };

        $this->total = $this->total->plus($amount);
    }

    public function addTax(string $code, BigDecimal $amount): void
    {
        $this->taxes[$code] = ($this->taxes[$code] ?? BigDecimal::zero())->plus($amount);
        $this->total = $this->total->plus($amount);
    }

    /**
     * @return array<string, BigDecimal>
     */
    public function amounts(): array
    {
        return [
            'accommodation' => $this->accommodation,
            'day_use' => $this->dayUse,
            'fees' => $this->fees,
            'extras' => $this->extras,
            'adjustments' => $this->adjustments,
            'total' => $this->total,
        ];
    }
}
