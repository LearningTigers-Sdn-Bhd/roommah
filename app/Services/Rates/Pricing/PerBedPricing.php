<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use App\Models\Rates\Rate;
use Brick\Money\Money;

/**
 * Bed rate multiplied by the number of beds sold.
 */
final class PerBedPricing extends NightlyPricing
{
    protected function priceNight(StayContext $stay, Rate $rate): NightPrice
    {
        $currency = $stay->currency;
        $base = Money::of((string) $rate->amount, $currency)->multipliedBy($stay->beds);

        return NightPrice::of($rate->date, $base, Money::zero($currency), Money::zero($currency));
    }

    public function discountUnits(StayContext $stay): int
    {
        return $stay->beds;
    }
}
