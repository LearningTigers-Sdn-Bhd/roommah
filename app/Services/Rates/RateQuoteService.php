<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rooms\SellUnit;
use App\Features\Packages;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\Rates\Pricing\DayUsePricing;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\Pricing\PackagePricing;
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
use Laravel\Pennant\Feature;
use LogicException;

/**
 * Stateless quote calculator for nightly stays and day-use blocks.
 * Restrictions are checked separately by RestrictionCheck (except day-use stop-sell).
 */
final class RateQuoteService
{
    public function __construct(
        private PackagePricing $packagePricing,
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

    /** @param list<int> $ages */
    public function dayTour(RatePlan $plan, CarbonImmutable $date, int $adults, array $ages): RateQuote
    {
        if ($plan->fixed_nights !== 0 || $plan->archived_at !== null || $adults < 1 || ! Feature::for($plan->loadMissing('property')->property)->active(Packages::class)) {
            return RateQuote::refused(RateQuote::REFUSAL_INVALID_STAY);
        }
        $parent = $plan->parent_rate_plan_id === null ? $plan : $plan->parent()->where('property_id', $plan->property_id)->active()->first();
        if (! $parent || $parent->fixed_nights !== 0) {
            return RateQuote::refused(RateQuote::REFUSAL_PLAN_ARCHIVED);
        }
        $room = new RoomType;
        $room->sell_unit = SellUnit::Room;
        $room->base_occupancy = 1;
        $room->property_id = $plan->property_id;
        $currency = $this->currencyFor($plan);
        $stay = $this->stayContext(new RateQuoteRequest($plan, $room, $date, $date, $adults, $ages), $parent, $currency);
        try {
            [$base,$extra] = $this->packagePricing->amounts($stay, $date);
        } catch (QuoteRefused $error) {
            return RateQuote::refused($error->reason, $error->date);
        }
        $price = NightPrice::of($date, $base, $extra, Money::zero($currency));

        return RateQuote::quoted([$this->derivedRateResolver->resolve($price, $plan, 1)]);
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

        if ($pricingPlan === null || $pricingPlan->property_id !== $plan->property_id || $pricingPlan->archived_at !== null) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_ARCHIVED);
        }

        if ($roomType->property_id !== $plan->property_id || ! $plan->roomTypes()->whereKey($roomType->id)->exists()) {
            throw new QuoteRefused(RateQuote::REFUSAL_ROOM_TYPE_NOT_SOLD);
        }

        $currency = $this->currencyFor($plan);
        $stay = $this->stayContext($request, $pricingPlan, $currency);
        if ($pricingPlan->pricing_basis === PricingBasis::Package && ! Feature::for($plan->property)->active(Packages::class)) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_NOT_NIGHTLY);
        }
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

        if ($strategy instanceof PackagePricing && $nights !== []) {
            $nights = $strategy->fit($plan, $nights, $stay->adults + count($stay->childAgeGroupIds));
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
            PricingBasis::Package => $this->packagePricing,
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
        [$adults, $childAgeGroupIds] = GuestAges::mapAges($pricingPlan->property_id, $request->adults, $request->childAges);

        $pax = $adults;
        if ($pricingPlan->pricing_basis === PricingBasis::Package) {
            $free = $pricingPlan->childPrices->where('pricing', AgeBandPricing::Free)->pluck('property_age_group_id')->all();
            $pax = $adults + $request->adults * ($request->beds - 1) + count(array_diff($childAgeGroupIds, $free));
        }

        return new StayContext(
            partyPax: $request->partyPax ?? $pax,
            ratePlan: $pricingPlan,
            roomType: $request->roomType,
            adults: $adults,
            childAgeGroupIds: $childAgeGroupIds,
            beds: $request->beds,
            currency: $currency,
            sharesWithChild: $adults === 1 && GuestAges::hasOlderChild($pricingPlan->property_id, $childAgeGroupIds),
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
}
