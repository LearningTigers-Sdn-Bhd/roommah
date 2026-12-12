<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Rates\Rate;
use App\Services\Rates\RateQuote;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/**
 * Matching occupancy amount if set, else adult rate x adults, plus single supplement when applicable
 * and per-age-group child pricing (percent uses the 1-adult price, rounded half up).
 */
final class PerGuestPricing extends NightlyPricing
{
    protected function priceNight(StayContext $stay, Rate $rate): NightPrice
    {
        $currency = $stay->currency;
        $plan = $stay->ratePlan;
        $occupancy = $rate->occupancyPrices->firstWhere('adults', $stay->adults);

        $base = $occupancy !== null
            ? Money::of($occupancy->amount, $currency)
            : Money::of((string) $rate->amount, $currency)->multipliedBy($stay->adults);

        $supplement = $occupancy === null && $stay->adults === 1 && ! $stay->sharesWithChild
            ? Money::of($plan->single_supplement, $currency)
            : Money::zero($currency);

        $oneAdultOccupancy = $rate->occupancyPrices->firstWhere('adults', 1);
        $oneAdult = Money::of($oneAdultOccupancy !== null ? $oneAdultOccupancy->amount : (string) $rate->amount, $currency);
        $childPrices = $plan->childPrices->keyBy('property_age_group_id');
        $extra = Money::zero($currency);

        foreach ($stay->childAgeGroupIds as $groupId) {
            $childPrice = $childPrices->get($groupId);

            if ($childPrice === null || ($childPrice->pricing !== AgeBandPricing::Free && $childPrice->value === null)) {
                throw new QuoteRefused(RateQuote::REFUSAL_CHILD_PRICE_MISSING, $rate->date);
            }

            $extra = $extra->plus(match ($childPrice->pricing) {
                AgeBandPricing::Free => Money::zero($currency),
                AgeBandPricing::Percent => $oneAdult->multipliedBy(
                    BigDecimal::of((string) $childPrice->value)->dividedBy(100, 8),
                    RoundingMode::HalfUp,
                ),
                AgeBandPricing::Fixed => Money::of((string) $childPrice->value, $currency),
            });
        }

        return NightPrice::of($rate->date, $base, $extra, $supplement);
    }

    public function discountUnits(StayContext $stay): int
    {
        return $stay->adults + count($stay->childAgeGroupIds);
    }
}
