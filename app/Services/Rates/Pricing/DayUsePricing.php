<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use App\Enums\Rates\PricingBasis;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Rates\RateQuote;
use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * Prices one day-use block for a specific date and duration in hours. Only stop-sell applies.
 */
final class DayUsePricing
{
    /**
     * @throws QuoteRefused
     */
    public function price(
        RatePlan $plan,
        RoomType $roomType,
        CarbonInterface $date,
        int $hours,
        string $currency,
        bool $ignoreStopSell = false,
        bool $ignoreHoursLimit = false,
    ): Money {
        if ($plan->pricing_basis !== PricingBasis::DayUse) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_NOT_DAY_USE);
        }

        if ($plan->archived_at !== null) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_ARCHIVED);
        }

        if ($roomType->property_id !== $plan->property_id || ! $plan->roomTypes()->whereKey($roomType->id)->exists()) {
            throw new QuoteRefused(RateQuote::REFUSAL_ROOM_TYPE_NOT_SOLD);
        }

        if (! $ignoreHoursLimit && ($hours < ($plan->day_use_min_hours ?? 1) || $hours > ($plan->day_use_max_hours ?? 24))) {
            throw new QuoteRefused(RateQuote::REFUSAL_HOURS_NOT_SOLD);
        }

        $rate = Rate::query()
            ->where('property_id', $plan->property_id)
            ->where('rate_plan_id', $plan->id)
            ->where('room_type_id', $roomType->id)
            ->whereDate('date', $date->toDateString())
            ->first();

        if ($rate !== null && $rate->stop_sell && ! $ignoreStopSell) {
            throw new QuoteRefused(RateQuote::REFUSAL_RESTRICTED, $date);
        }

        $price = $rate?->hourPrices()->where('hours', $hours)->first();

        if ($price === null) {
            throw new QuoteRefused(RateQuote::REFUSAL_NO_HOUR_PRICE, $date);
        }

        return Money::of($price->amount, $currency);
    }
}
