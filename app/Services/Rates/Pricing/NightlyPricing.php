<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use App\Models\Rates\Rate;
use App\Services\Rates\RateQuote;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Base strategy for plans priced from daily `rates` rows.
 * Complimentary plans price nights with no rate row at 0.00; explicit rate rows still apply.
 */
abstract class NightlyPricing implements StayPricing
{
    public function priceStay(StayContext $stay, CarbonImmutable $arrival, CarbonImmutable $departure): array
    {
        $rates = Rate::query()
            ->with('occupancyPrices')
            ->where('property_id', $stay->ratePlan->property_id)
            ->where('rate_plan_id', $stay->ratePlan->id)
            ->where('room_type_id', $stay->roomType->id)
            ->where('date', '>=', $arrival->toDateString())
            ->where('date', '<', $departure->toDateString())
            ->get()
            ->keyBy(static fn (Rate $rate): string => $rate->date->toDateString());

        $nights = [];

        for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
            $rate = $rates->get($date->toDateString());

            if (($rate === null || $rate->amount === null) && $stay->ratePlan->is_complimentary) {
                $zero = Money::zero($stay->currency);
                $nights[] = NightPrice::of($date, $zero, $zero, $zero);

                continue;
            }

            if ($rate === null || $rate->amount === null) {
                throw new QuoteRefused(RateQuote::REFUSAL_RATE_MISSING, $date);
            }

            $nights[] = $this->priceNight($stay, $rate);
        }

        if ($nights === []) {
            throw new QuoteRefused(RateQuote::REFUSAL_INVALID_STAY);
        }

        return $nights;
    }

    /**
     * @throws QuoteRefused
     */
    abstract protected function priceNight(StayContext $stay, Rate $rate): NightPrice;
}
