<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Enums\Catalogues\ChargingUnit;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanInclusion;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\Pricing\QuoteRefused;
use Brick\Money\AllocationMode;
use Brick\Money\Money;

final class InclusionAllocator
{
    /** @param iterable<RatePlanInclusion> $items
     * @return array<int, Money>
     */
    public function lines(iterable $items, Money $amount, int $guests, bool $first): array
    {
        $lines = [];
        foreach ($items as $item) {
            $units = match ($item->charging_unit) {
                ChargingUnit::PerGuestNight => $guests,
                ChargingUnit::PerNight => 1,
                ChargingUnit::PerGuest => $first ? $guests : 0,
                ChargingUnit::PerStay, ChargingUnit::PerItem => $first ? 1 : 0,
            };
            $line = Money::of($item->allocated_amount, $amount->getCurrency())->multipliedBy($units * $item->quantity);
            if ($line->isPositive()) {
                $lines[$item->id] = $line;
            }
        }

        return $lines;
    }

    /** @param non-empty-list<NightPrice> $nights
     * @return non-empty-list<NightPrice>
     */
    public function fit(RatePlan $plan, array $nights, int $guests): array
    {
        $items = RatePlanInclusion::query()->where('property_id', $plan->property_id)->where('rate_plan_id', $plan->id)->get();
        $zero = Money::zero($nights[0]->base->getCurrency());
        $room = $extra = $zero;
        $included = [];
        foreach ($nights as $i => $night) {
            $included[] = $cost = Money::sum($zero, ...array_values($this->lines($items, $zero, $guests, $i === 0)));
            $room = $room->plus($night->total())->minus($cost);
            $extra = $extra->plus($night->extra);
        }
        if ($room->isNegative()) {
            throw new QuoteRefused('package_below_inclusions');
        }
        if ($included[0]->isZero()) {
            return $nights;
        }
        $shares = $room->allocate(array_fill(0, count($nights), 1), AllocationMode::FloorToFirst);
        $totals = array_map(fn (Money $share, Money $cost): Money => $share->plus($cost), $shares, $included);
        $extras = $extra->isZero() ? array_fill(0, count($nights), $zero) : $extra->allocate(array_map(fn (Money $sum): string => (string) $sum->getMinorAmount(), $totals), AllocationMode::FloorToLargestRemainder);
        foreach ($nights as $i => $night) {
            $nights[$i] = NightPrice::of($night->date, $totals[$i]->minus($extras[$i]), $extras[$i], $zero);
        }

        return $nights;
    }
}
