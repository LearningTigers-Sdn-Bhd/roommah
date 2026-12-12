<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\PropertyAgeGroup;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/**
 * Splits a unit's children by the child prices of a per-guest charge item and prices each child row.
 */
final class ChargeChildPrices
{
    /**
     * @param  list<int>  $childAges
     */
    public function split(ChargeItem $item, array $childAges, int $children): ?ChildPriceSplit
    {
        if (! $item->charging_unit->pricesChildren() || $children === 0) {
            return null;
        }

        $prices = $item->childPrices()->get()->keyBy('property_age_group_id');

        if ($prices->isEmpty()) {
            return null;
        }

        $ageGroups = PropertyAgeGroup::query()
            ->where('property_id', $item->property_id)
            ->orderBy('min_age')
            ->get();

        $counts = [];

        foreach ($childAges as $age) {
            $group = $ageGroups->first(static fn (PropertyAgeGroup $g): bool => $age >= $g->min_age && $age <= $g->max_age);

            if ($group !== null) {
                $counts[$group->id] = ($counts[$group->id] ?? 0) + 1;
            }
        }

        $groups = [];

        foreach ($ageGroups as $group) {
            $count = $counts[$group->id] ?? 0;
            $price = $prices->get($group->id);

            if ($count === 0 || $price === null || $price->pricing === AgeBandPricing::Free) {
                continue;
            }

            $groups[] = [
                'age_group_id' => $group->id,
                'count' => $count,
                'pricing' => $price->pricing,
                'value' => $price->value,
            ];
        }

        $priced = 0;

        foreach ($counts as $groupId => $count) {
            if ($prices->has($groupId)) {
                $priced += $count;
            }
        }

        return new ChildPriceSplit(max(0, $children - $priced), $groups);
    }

    /**
     * @param  array{pricing: AgeBandPricing, value: string|null}|null  $childPrice
     */
    public function rowAmount(?array $childPrice, Money $adultAmount, ?Money $defaultAmount): Money
    {
        return $childPrice === null
            ? $adultAmount
            : $this->amount($childPrice['pricing'], $childPrice['value'], $adultAmount, $defaultAmount);
    }

    public function amount(AgeBandPricing $pricing, ?string $value, Money $adultAmount, ?Money $defaultAmount): Money
    {
        if ($pricing === AgeBandPricing::Fixed) {
            return Money::of($value ?? '0', $adultAmount->getCurrency(), roundingMode: RoundingMode::Down);
        }

        return ($defaultAmount ?? $adultAmount)->multipliedBy(
            BigDecimal::of($value ?? '100')->dividedBy(100, 4, RoundingMode::Down),
            RoundingMode::Down,
        );
    }
}
