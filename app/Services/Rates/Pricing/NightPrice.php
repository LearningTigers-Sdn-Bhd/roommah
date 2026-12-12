<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * The price of one night: base, extra guests/children, supplement, and long-stay discount.
 */
final readonly class NightPrice
{
    public function __construct(
        public CarbonInterface $date,
        public Money $base,
        public Money $extra,
        public Money $supplement,
        public Money $discountAmount,
    ) {}

    public static function of(CarbonInterface $date, Money $base, Money $extra, Money $supplement): self
    {
        return new self($date, $base, $extra, $supplement, Money::zero($base->getCurrency()));
    }

    public function withDiscount(Money $discountAmount): self
    {
        return new self($this->date, $this->base, $this->extra, $this->supplement, $discountAmount);
    }

    public function total(): Money
    {
        return $this->base->plus($this->extra)->plus($this->supplement);
    }

    public function net(): Money
    {
        return $this->total()->minus($this->discountAmount);
    }
}
