<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Enums\Channels\ChannelSellMode;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\Weekday;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanArrivalWeekday;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\NightAvailability;
use App\Services\Rates\DerivedRateResolver;
use App\Services\Rates\Pricing\PerBedPricing;
use App\Services\Rates\Pricing\PerGuestPricing;
use App\Services\Rates\Pricing\PerRoomPricing;
use App\Services\Rates\Pricing\QuoteRefused;
use App\Services\Rates\Pricing\StayContext;
use App\Services\Rates\Pricing\StayPricing;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Calculates live channel availability, rates and selling restrictions at send time from Roommah's availability and
 * pricing services. Never reads or stores a cached copy of sent rates.
 */
final class ChannelAriValues
{
    public function __construct(
        private AvailabilityService $availability,
        private PerRoomPricing $perRoomPricing,
        private PerGuestPricing $perGuestPricing,
        private PerBedPricing $perBedPricing,
        private DerivedRateResolver $resolver,
        private ChannelCapability $capability,
    ) {}

    /**
     * Free units by date for each room type of one property.
     *
     * @param  iterable<RoomType>  $roomTypes
     * @return array<int, array<string, array{availability: int}>>
     */
    public function availability(iterable $roomTypes, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $result = [];

        foreach ($this->availability->nightsForRoomTypes($roomTypes, $from, $to->addDay()) as $roomTypeId => $nights) {
            foreach ($nights as $night) {
                /** @var NightAvailability $night */
                $result[$roomTypeId][$night->date->toDateString()] = ['availability' => $night->available];
            }
        }

        return $result;
    }

    /**
     * Values of one pair by date: `rate` (per room) or `rates` (per person) and all selling restrictions.
     *
     * @return array<string, array<string, mixed>>
     */
    public function restrictions(
        RatePlan $plan,
        RoomType $roomType,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $currency,
        ChannelSellMode $sellMode = ChannelSellMode::PerRoom,
    ): array {
        $plan->loadMissing(['parent.childPrices', 'childPrices', 'arrivalWeekdays']);
        $allowedDays = $plan->arrivalWeekdays->isEmpty()
            ? null
            : $plan->arrivalWeekdays->map(static fn (RatePlanArrivalWeekday $row): Weekday => $row->weekday)->all();

        $own = Rate::query()
            ->where('property_id', $plan->property_id)
            ->where('rate_plan_id', $plan->id)
            ->where('room_type_id', $roomType->id)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->keyBy(static fn (Rate $rate): string => $rate->date->toDateString());

        $channelAdults = $this->capability->channelAdults($roomType);
        $occupancies = $sellMode->occupancies($channelAdults);
        $prices = $this->nightlyPrices($plan, $roomType, $from, $to, $currency, $occupancies);
        $values = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $row = $own->get($key);
            $price = $prices[$key] ?? null;
            $price = $price !== null && count($price) === count($occupancies) ? $price : null;
            $closedByWeekday = $allowedDays !== null && ! in_array(Weekday::forDate($date), $allowedDays, true);

            $value = [
                'stop_sell' => $price === null || (bool) $row?->stop_sell,
                'closed_to_arrival' => $closedByWeekday || (bool) $row?->closed_to_arrival,
                'closed_to_departure' => (bool) $row?->closed_to_departure,
                'min_stay_arrival' => max(1, (int) $row?->min_stay),
                'max_stay' => (int) $row?->max_stay,
            ];

            if ($price !== null) {
                $value += $sellMode === ChannelSellMode::PerPerson
                    ? ['rates' => array_map(static fn (int $adults): array => ['occupancy' => $adults, 'rate' => $price[$adults]], $occupancies)]
                    : ['rate' => $price[$channelAdults]];
            }

            $values[$key] = $value;
        }

        return $values;
    }

    /**
     * Prices of an own-rate or derived plan, by date then adult count. Dates without a positive price are omitted so
     * they go out as stop-sell with no rate.
     *
     * @param  list<int>  $occupancies
     * @return array<string, array<int, string>>
     */
    private function nightlyPrices(
        RatePlan $plan,
        RoomType $roomType,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $currency,
        array $occupancies,
    ): array {
        $pricingPlan = $plan->parent ?? $plan;

        if (in_array($pricingPlan->pricing_basis, [PricingBasis::DayUse, PricingBasis::Package], true)) {
            return [];
        }

        $dates = Rate::query()
            ->where('property_id', $pricingPlan->property_id)
            ->where('rate_plan_id', $pricingPlan->id)
            ->where('room_type_id', $roomType->id)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereNotNull('amount')
            ->orderBy('date')
            ->pluck('date')
            ->map(static fn (mixed $date): CarbonImmutable => CarbonImmutable::parse($date));

        $strategy = $this->strategyFor($pricingPlan->pricing_basis);
        $prices = [];

        foreach ($this->runs(array_values($dates->all())) as [$start, $end]) {
            foreach ($occupancies as $adults) {
                $stay = new StayContext($pricingPlan, $roomType, $adults, [], 1, $currency);

                try {
                    $nights = $strategy->priceStay($stay, $start, $end->addDay());
                } catch (QuoteRefused) {
                    continue;
                }

                foreach ($nights as $night) {
                    $night = $plan->parent === null
                        ? $night
                        : $this->resolver->resolve($night, $plan, $strategy->discountUnits($stay));
                    $this->put($prices, $night->date->toDateString(), $adults, $night->total());
                }
            }
        }

        return $prices;
    }

    private function strategyFor(PricingBasis $basis): StayPricing
    {
        return match ($basis) {
            PricingBasis::Package => throw new \LogicException('Package prices require an arrival date.'),
            PricingBasis::PerRoom => $this->perRoomPricing,
            PricingBasis::PerGuest => $this->perGuestPricing,
            PricingBasis::PerBed => $this->perBedPricing,
            PricingBasis::DayUse => throw new \LogicException('Day use plans are never priced for channels.'),
        };
    }

    /**
     * @param  array<string, array<int, string>>  $prices
     */
    private function put(array &$prices, string $date, int $adults, Money $price): void
    {
        if ($price->isPositive()) {
            $prices[$date][$adults] = (string) $price->getAmount();
        }
    }

    /**
     * Groups consecutive dates into inclusive `[start, end]` runs.
     *
     * @param  list<CarbonImmutable>  $dates
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function runs(array $dates): array
    {
        $runs = [];

        foreach ($dates as $date) {
            $last = array_key_last($runs);

            if ($last !== null && $runs[$last][1]->addDay()->isSameDay($date)) {
                $runs[$last][1] = $date;

                continue;
            }

            $runs[] = [$date, $date];
        }

        return $runs;
    }
}
