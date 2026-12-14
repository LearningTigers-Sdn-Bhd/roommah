<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use Brick\Money\Money;

/**
 * One tax of a stay, named from the tax record. An inclusive tax is already part of the price.
 */
final readonly class OnlineTaxLine
{
    public function __construct(
        public string $name,
        public Money $amount,
        public bool $inclusive,
    ) {}
}
