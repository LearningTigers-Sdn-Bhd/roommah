<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Data\Rates\RateCalendarCellData;
use App\Data\Rates\RateCalendarData;
use App\Data\Rates\RateCalendarEndingData;
use App\Data\Rates\RateCalendarPlanData;
use App\Data\Rates\RateCalendarRoomTypeData;
use App\Data\Rates\RatePlanSavedPricesData;
use App\Enums\Rates\PricingBasis;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Rates\Pricing\NightPrice;
use Brick\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Builds the property-scoped rate calendar grid in a fixed number of queries.
 * Active linked plan/room-type pairs only; derived plans show parent prices and child restrictions.
 */
final class RateCalendarService
{
    public function __construct(
        private DerivedRateResolver $resolver,
        private RatesEndingCheck $ratesEndingCheck,
    ) {}

    public function forRange(
        Property $property,
        CarbonInterface $from,
        CarbonInterface $to,
        CarbonInterface $today,
        string $currency,
    ): RateCalendarData {
        $start = $from->toImmutable()->startOfDay();
        $end = $to->toImmutable()->startOfDay();

        [$roomTypes, $plans, $rows] = $this->planRows($property, $start, $end, $currency);

        $groups = [];

        foreach ($roomTypes as $roomType) {
            $planRows = $rows[$roomType->id] ?? [];

            if ($planRows !== []) {
                $groups[] = RateCalendarRoomTypeData::fromModel($roomType, $planRows);
            }
        }

        return new RateCalendarData(
            from: $start->toDateString(),
            to: $end->toDateString(),
            dates: $this->datesOf($start, $end),
            roomTypes: $groups,
            ending: $this->ending($property->id, $plans, $roomTypes, $today),
        );
    }

    public function forPlan(
        Property $property,
        RatePlan $ratePlan,
        CarbonInterface $from,
        CarbonInterface $to,
        string $currency,
    ): RatePlanSavedPricesData {
        $start = $from->toImmutable()->startOfDay();
        $end = $to->toImmutable()->startOfDay();

        [$roomTypes, , $rows] = $this->planRows($property, $start, $end, $currency, $ratePlan);

        $groups = [];

        foreach ($roomTypes as $roomType) {
            $planRows = $rows[$roomType->id] ?? [];

            if ($planRows !== []) {
                $groups[] = RateCalendarRoomTypeData::fromModel($roomType, $planRows);
            }
        }

        return new RatePlanSavedPricesData(
            from: $start->toDateString(),
            to: $end->toDateString(),
            dates: $this->datesOf($start, $end),
            roomTypes: $groups,
        );
    }

    /**
     * @return array{0: EloquentCollection<int, RoomType>, 1: EloquentCollection<int, RatePlan>, 2: array<int, list<RateCalendarPlanData>>}
     */
    private function planRows(
        Property $property,
        CarbonInterface $start,
        CarbonInterface $end,
        string $currency,
        ?RatePlan $only = null,
    ): array {
        $roomTypes = $property->roomTypes()->active()->ordered()->get();
        $plans = $only === null
            ? $property->ratePlans()->active()->ordered()->with(['roomTypes', 'parent'])->get()
            : new EloquentCollection([$only->loadMissing(['roomTypes', 'parent'])]);

        $rateSourceIds = $only === null
            ? array_values(array_map(intval(...), $plans->modelKeys()))
            : ($only->parent_rate_plan_id !== null ? [$only->id, $only->parent_rate_plan_id] : [$only->id]);

        $rates = ($rateSourceIds === [] || $roomTypes->isEmpty())
            ? new Collection
            : Rate::query()
                ->where('property_id', $property->id)
                ->whereIn('rate_plan_id', $rateSourceIds)
                ->whereIn('room_type_id', $roomTypes->modelKeys())
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->with(['occupancyPrices', 'hourPrices'])
                ->orderBy('date')
                ->get()
                ->groupBy(static fn (Rate $rate): string => $rate->rate_plan_id.'-'.$rate->room_type_id);

        $rows = [];

        foreach ($roomTypes as $roomType) {
            $planRows = [];

            foreach ($plans as $plan) {
                if (! $plan->roomTypes->contains('id', $roomType->id)) {
                    continue;
                }

                $planRows[] = RateCalendarPlanData::fromModel(
                    $plan,
                    $this->cells($plan, $roomType, $rates, $currency),
                );
            }

            $rows[$roomType->id] = $planRows;
        }

        return [$roomTypes, $plans, $rows];
    }

    /**
     * @param  Collection<string, EloquentCollection<int, Rate>>  $rates
     * @return list<RateCalendarCellData>
     */
    private function cells(RatePlan $plan, RoomType $roomType, Collection $rates, string $currency): array
    {
        $own = $rates->get($plan->id.'-'.$roomType->id) ?? new EloquentCollection;

        if ($plan->pricing_basis === PricingBasis::DayUse) {
            return array_values($own->map(static fn (Rate $rate): RateCalendarCellData => RateCalendarCellData::forDayUse($rate))->all());
        }

        if ($plan->parent_rate_plan_id === null) {
            return array_values($own->map(static fn (Rate $rate): RateCalendarCellData => RateCalendarCellData::fromRate($rate, $rate->amount))->all());
        }

        $cells = [];
        $parentRates = $rates->get($plan->parent_rate_plan_id.'-'.$roomType->id) ?? new EloquentCollection;

        foreach ($parentRates as $parentRate) {
            if ($parentRate->amount !== null) {
                $dateKey = $parentRate->date->toDateString();
                $cells[$dateKey] = RateCalendarCellData::priceOnly(
                    $dateKey,
                    $this->derivedAmount($plan, $parentRate->date, $parentRate->amount, $currency),
                );
            }
        }

        foreach ($own as $rate) {
            $dateKey = $rate->date->toDateString();
            $cells[$dateKey] = RateCalendarCellData::fromRate($rate, ($cells[$dateKey] ?? null)?->amount);
        }

        ksort($cells);

        return array_values($cells);
    }

    private function derivedAmount(RatePlan $plan, CarbonInterface $date, string $amount, string $currency): string
    {
        $zero = Money::zero($currency);
        $night = NightPrice::of($date, Money::of($amount, $currency), $zero, $zero);

        return (string) $this->resolver->resolve($night, $plan, 1)->total()->getAmount();
    }

    /**
     * @param  EloquentCollection<int, RatePlan>  $plans
     * @param  EloquentCollection<int, RoomType>  $roomTypes
     * @return list<RateCalendarEndingData>
     */
    private function ending(int $propertyId, EloquentCollection $plans, EloquentCollection $roomTypes, CarbonInterface $today): array
    {
        $ownPricePlans = $plans->filter(static fn (RatePlan $plan): bool => $plan->parent_rate_plan_id === null && ! $plan->is_complimentary);
        $planIds = array_values(array_map(intval(...), $ownPricePlans->modelKeys()));
        $pricedUntil = $this->ratesEndingCheck->pricedUntilByPlan($propertyId, $planIds);

        $ending = [];

        foreach ($ownPricePlans as $plan) {
            $names = [];

            foreach ($roomTypes as $roomType) {
                if (
                    $plan->roomTypes->contains('id', $roomType->id)
                    && $this->ratesEndingCheck->isEnding($pricedUntil[$plan->id][$roomType->id] ?? null, $today)
                ) {
                    $names[] = $roomType->name;
                }
            }

            if ($names !== []) {
                $ending[] = RateCalendarEndingData::fromModel($plan, $names);
            }
        }

        return $ending;
    }

    /**
     * @return list<string>
     */
    private function datesOf(CarbonInterface $start, CarbonInterface $end): array
    {
        $dates = [];

        for ($date = $start->toImmutable(); $date->lte($end); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        return $dates;
    }
}
