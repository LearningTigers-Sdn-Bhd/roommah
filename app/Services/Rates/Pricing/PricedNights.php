<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

/**
 * The nights of a stay priced by a strategy, before long-stay discounts.
 */
final readonly class PricedNights
{
    /**
     * @param  non-empty-list<NightPrice>  $nights
     */
    public function __construct(
        public array $nights,
        public int $discountUnits,
    ) {}
}
