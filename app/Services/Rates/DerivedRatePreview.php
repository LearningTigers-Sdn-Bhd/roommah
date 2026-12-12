<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Rates\RateDerivation;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Rates\Pricing\NightPrice;
use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * Previews what a derivation would produce from the parent's rate on a date without saving.
 */
final class DerivedRatePreview
{
    public function __construct(
        private DerivedRateResolver $resolver,
    ) {}

    /**
     * @return list<array{room_type_id: int, name: string, parent_amount: string|null, derived_amount: string|null}>
     */
    public function preview(
        RatePlan $plan,
        RatePlan $parent,
        RateDerivation $derivation,
        string $value,
        CarbonInterface $date,
        string $currency,
    ): array {
        $derived = new RatePlan(['derivation' => $derivation, 'derivation_value' => $value]);
        $roomTypes = $plan->roomTypes()->active()->ordered()->get();

        $rates = Rate::query()
            ->where('property_id', $parent->property_id)
            ->where('rate_plan_id', $parent->id)
            ->whereIn('room_type_id', $roomTypes->pluck('id'))
            ->whereDate('date', $date->toDateString())
            ->whereNotNull('amount')
            ->pluck('amount', 'room_type_id');

        return array_values($roomTypes->map(function (RoomType $roomType) use ($rates, $derived, $date, $currency): array {
            $amount = $rates->get($roomType->id);

            if ($amount === null) {
                return [
                    'room_type_id' => $roomType->id,
                    'name' => $roomType->name,
                    'parent_amount' => null,
                    'derived_amount' => null,
                ];
            }

            $zero = Money::zero($currency);
            $night = NightPrice::of($date, Money::of((string) $amount, $currency), $zero, $zero);

            return [
                'room_type_id' => $roomType->id,
                'name' => $roomType->name,
                'parent_amount' => (string) $night->total()->getAmount(),
                'derived_amount' => (string) $this->resolver->resolve($night, $derived, 1)->total()->getAmount(),
            ];
        })->all());
    }
}
