<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Rates\PricingBasis;
use App\Enums\Rooms\SellUnit;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\Rates\Pricing\DayUsePricing;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\Pricing\PerBedPricing;
use App\Services\Rates\Pricing\PerGuestPricing;
use App\Services\Rates\Pricing\PerRoomPricing;
use App\Services\Rates\Pricing\PricedNights;
use App\Services\Rates\Pricing\QuoteRefused;
use App\Services\Rates\Pricing\StayContext;
use App\Services\Rates\Pricing\StayPricing;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use LogicException;

/**
 * Stateless quote calculator for nightly stays and day-use blocks.
 * Restrictions are checked separately by RestrictionCheck (except day-use stop-sell).
 */
final class RateQuoteService
{
    public function __construct(
        private PerRoomPricing $perRoomPricing,
        private PerGuestPricing $perGuestPricing,
        private PerBedPricing $perBedPricing,
        private DayUsePricing $dayUsePricing,
        private FirstBusinessDate $firstBusinessDate,
        private DerivedRateResolver $derivedRateResolver,
        private StayDiscount $stayDiscount,
    ) {}

    public function quote(RateQuoteRequest $request): RateQuote
    {
        try {
            $priced = $this->priceNights($request);
        } catch (QuoteRefused $refused) {
            return RateQuote::refused($refused->reason, $refused->date);
        }

        $request->ratePlan->loadMissing('stayDiscounts');
        $nights = $this->stayDiscount->apply($request->ratePlan->stayDiscounts, $priced->nights, $priced->discountUnits);

        return RateQuote::quoted($nights);
    }

    public function quoteDayUse(
        RoomType $roomType,
        RatePlan $plan,
        CarbonInterface $date,
        int $hours,
        bool $ignoreStopSell = false,
        bool $ignoreHoursLimit = false,
    ): DayUseQuote {
        $currency = $this->currencyFor($plan);

        try {
            return DayUseQuote::quoted(
                $this->dayUsePricing->price($plan, $roomType, $date, $hours, $currency, $ignoreStopSell, $ignoreHoursLimit),
            );
        } catch (QuoteRefused $refused) {
            return DayUseQuote::refused($refused->reason, $refused->date);
        }
    }

    /**
     * Price every night of a stay before long-stay discounts.
     *
     * @throws QuoteRefused
     */
    public function priceNights(RateQuoteRequest $request): PricedNights
    {
        $plan = $request->ratePlan;
        $roomType = $request->roomType;
        $arrival = $request->arrival->toImmutable()->startOfDay();
        $departure = $request->departure->toImmutable()->startOfDay();

        if ($arrival->diffInDays($departure) < 1) {
            throw new QuoteRefused(RateQuote::REFUSAL_INVALID_STAY);
        }

        if ($request->adults < 1 && ! $this->isChildBed($roomType, $request->adults, $request->childAges, $request->beds)) {
            throw new QuoteRefused(RateQuote::REFUSAL_ADULTS_REQUIRED);
        }

        if ($request->beds < 1) {
            throw new QuoteRefused(RateQuote::REFUSAL_BEDS_REQUIRED);
        }

        if ($plan->pricing_basis === PricingBasis::DayUse) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_NOT_NIGHTLY);
        }

        if ($plan->archived_at !== null) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_ARCHIVED);
        }

        $pricingPlan = $plan->parent_rate_plan_id === null ? $plan : $plan->loadMissing('parent')->parent;

        if ($pricingPlan === null || $pricingPlan->archived_at !== null) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_ARCHIVED);
        }

        if ($roomType->property_id !== $plan->property_id || ! $plan->roomTypes()->whereKey($roomType->id)->exists()) {
            throw new QuoteRefused(RateQuote::REFUSAL_ROOM_TYPE_NOT_SOLD);
        }

        $currency = $this->currencyFor($plan);
        $stay = $this->stayContext($request, $pricingPlan, $currency);
        $strategy = $this->strategyFor($pricingPlan->pricing_basis);
        $unpriced = [];

        try {
            $nights = $strategy->priceStay($stay, $arrival, $departure);
        } catch (QuoteRefused $refused) {
            $goLive = $this->goLiveFor($pricingPlan, $refused);

            if ($goLive === null) {
                throw $refused;
            }

            $zero = Money::zero($currency);

            for ($date = $arrival; $date->lt($departure) && $date->lt($goLive); $date = $date->addDay()) {
                $unpriced[] = NightPrice::of($date, $zero, $zero, $zero);
            }

            $nights = $goLive->lt($departure) ? $strategy->priceStay($stay, $goLive, $departure) : [];
        }

        $units = $strategy->discountUnits($stay);

        if ($nights !== [] && $pricingPlan->id !== $plan->id) {
            $nights = array_map(
                fn (NightPrice $night): NightPrice => $this->derivedRateResolver->resolve($night, $plan, $units),
                $nights,
            );
        }

        $all = [...$unpriced, ...$nights];

        if ($all === []) {
            throw new QuoteRefused(RateQuote::REFUSAL_INVALID_STAY);
        }

        return new PricedNights($all, $units);
    }

    /**
     * @param  list<int>  $childAges
     */
    public function isChildBed(RoomType $roomType, int $adults, array $childAges, int $beds = 1): bool
    {
        return $roomType->sell_unit === SellUnit::Bed && $adults === 0 && count($childAges) === 1 && $beds === 1;
    }

    private function strategyFor(PricingBasis $basis): StayPricing
    {
        return match ($basis) {
            PricingBasis::PerRoom => $this->perRoomPricing,
            PricingBasis::PerGuest => $this->perGuestPricing,
            PricingBasis::PerBed => $this->perBedPricing,
            PricingBasis::DayUse => throw new LogicException('Day use plans are not priced with a nightly strategy.'),
        };
    }

    private function currencyFor(RatePlan $plan): string
    {
        $plan->loadMissing('property.settings');
        $currency = $plan->property->settings?->currency;

        if (! is_string($currency) || $currency === '') {
            throw new InvalidArgumentException('The property needs settings with a currency to quote rates.');
        }

        return $currency;
    }

    private function stayContext(RateQuoteRequest $request, RatePlan $pricingPlan, string $currency): StayContext
    {
        $pricingPlan->loadMissing('childPrices');
        [$adults, $childAgeGroupIds] = $this->mapAges($pricingPlan->property_id, $request->adults, $request->childAges);

        return new StayContext(
            ratePlan: $pricingPlan,
            roomType: $request->roomType,
            adults: $adults,
            childAgeGroupIds: $childAgeGroupIds,
            beds: $request->beds,
            currency: $currency,
            sharesWithChild: $adults === 1 && $this->hasOlderChild($pricingPlan->property_id, $childAgeGroupIds),
        );
    }

    private function goLiveFor(RatePlan $pricingPlan, QuoteRefused $refused): ?CarbonImmutable
    {
        if ($refused->reason !== RateQuote::REFUSAL_RATE_MISSING || $refused->date === null) {
            return null;
        }

        $pricingPlan->loadMissing('property');
        $goLive = $this->firstBusinessDate->date($pricingPlan->property);

        return $goLive !== null && $refused->date->toImmutable()->startOfDay()->lt($goLive) ? $goLive : null;
    }

    /**
     * @param  list<int>  $childAgeGroupIds
     */
    private function hasOlderChild(int $propertyId, array $childAgeGroupIds): bool
    {
        if ($childAgeGroupIds === []) {
            return false;
        }

        $groups = PropertyAgeGroup::query()->where('property_id', $propertyId)->orderBy('min_age')->pluck('id')->all();
        $infantBand = count($groups) > 1 ? (int) $groups[0] : null;

        return array_any($childAgeGroupIds, static fn (int $groupId): bool => $groupId !== $infantBand);
    }

    /**
     * Maps each child age to the property's age group. Ages past the last group count as adults.
     *
     * @param  list<int>  $childAges
     * @return array{0: int, 1: list<int>}
     */
    private function mapAges(int $propertyId, int $adults, array $childAges): array
    {
        $groupIds = [];

        if ($childAges === []) {
            return [$adults, $groupIds];
        }

        $groups = PropertyAgeGroup::query()->where('property_id', $propertyId)->orderBy('min_age')->get();

        foreach ($childAges as $age) {
            $group = $groups->first(static fn (PropertyAgeGroup $group): bool => $age >= $group->min_age && $age <= $group->max_age);

            if ($group === null) {
                $adults++;
            } else {
                $groupIds[] = $group->id;
            }
        }

        return [$adults, $groupIds];
    }
}
