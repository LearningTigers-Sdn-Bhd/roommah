<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use App\Models\Rates\Rate;
use Brick\Money\Money;

/**
 * Adult-count occupancy override replaces room price and extra-adult charge; flat child fee always applies.
 */
final class PerRoomPricing extends NightlyPricing
{
    protected function priceNight(StayContext $stay, Rate $rate): NightPrice
    {
        $currency = $stay->currency;
        $plan = $stay->ratePlan;
        $childFee = Money::of($plan->extra_child_amount, $currency)->multipliedBy(count($stay->childAgeGroupIds));
        $occupancy = $rate->occupancyPrices->firstWhere('adults', $stay->adults);

        if ($occupancy !== null) {
            return NightPrice::of($rate->date, Money::of($occupancy->amount, $currency), $childFee, Money::zero($currency));
        }

        $extraAdults = max(0, $stay->adults - $stay->roomType->base_occupancy);
        $extra = Money::of($plan->extra_adult_amount, $currency)->multipliedBy($extraAdults)->plus($childFee);

        return NightPrice::of($rate->date, Money::of((string) $rate->amount, $currency), $extra, Money::zero($currency));
    }

    public function discountUnits(StayContext $stay): int
    {
        return 1;
    }
}
