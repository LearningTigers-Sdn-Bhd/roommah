<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use Carbon\CarbonImmutable;

/**
 * Prices the nights of a stay for one pricing basis. Open to additional strategies (e.g. Package in phase 23).
 */
interface StayPricing
{
    /**
     * One NightPrice per night from arrival up to, not including, departure.
     *
     * @return non-empty-list<NightPrice>
     *
     * @throws QuoteRefused
     */
    public function priceStay(StayContext $stay, CarbonImmutable $arrival, CarbonImmutable $departure): array;

    /**
     * Number of units an amount adjustment or discount applies to: guests, beds, or rooms.
     */
    public function discountUnits(StayContext $stay): int;
}
