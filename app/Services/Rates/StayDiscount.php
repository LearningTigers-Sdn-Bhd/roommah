<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Rates\StayDiscountType;
use App\Models\Rates\RatePlanStayDiscount;
use App\Services\Rates\Pricing\NightPrice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Support\Collection;

/**
 * Applies the longest qualifying long-stay discount rule from `from_night` onward, with a zero floor.
 */
final class StayDiscount
{
    /**
     * @param  Collection<int, RatePlanStayDiscount>  $rules
     */
    public function ruleFor(Collection $rules, int $nights): ?RatePlanStayDiscount
    {
        return $rules
            ->filter(static fn (RatePlanStayDiscount $rule): bool => $rule->min_nights <= $nights)
            ->sortByDesc('min_nights')
            ->first();
    }

    /**
     * @param  Collection<int, RatePlanStayDiscount>  $rules
     * @param  non-empty-list<NightPrice>  $nights
     * @return non-empty-list<NightPrice>
     */
    public function apply(Collection $rules, array $nights, int $units): array
    {
        $rule = $this->ruleFor($rules, count($nights));

        if ($rule === null) {
            return $nights;
        }

        $discounted = [];

        foreach ($nights as $index => $night) {
            $discounted[] = $index + 1 >= $rule->from_night
                ? $night->withDiscount($this->discountFor($rule, $night, $units))
                : $night;
        }

        return $discounted;
    }

    private function discountFor(RatePlanStayDiscount $rule, NightPrice $night, int $units): Money
    {
        $total = $night->total();
        $discount = $rule->discount_type === StayDiscountType::Percent
            ? $total->multipliedBy(BigDecimal::of($rule->value)->dividedBy(100, 8), RoundingMode::HalfUp)
            : Money::of($rule->value, $total->getCurrency())->multipliedBy($rule->per_room ? 1 : $units);

        return $discount->isGreaterThan($total) ? $total : $discount;
    }
}
