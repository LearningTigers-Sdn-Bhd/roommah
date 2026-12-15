<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Enums\Rates\EarlyDeparturePolicy;
use App\Enums\Rates\PackageUnit;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlan>
 */
final class RatePlanFactory extends Factory
{
    protected $model = RatePlan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->words(2, true),
            'description' => null,
            'is_complimentary' => false,
            'pricing_basis' => PricingBasis::PerRoom,
            'extra_adult_amount' => '0.00',
            'extra_child_amount' => '0.00',
            'single_supplement' => '0.00',
            'company_access' => 'everyone',
            'company_at_desk' => true,
            'company_in_portal' => false,
            'company_market' => 'all',
            'parent_rate_plan_id' => null,
            'derivation' => null,
            'derivation_value' => null,
            'day_use_min_hours' => null,
            'day_use_max_hours' => null,
            'day_use_from' => null,
            'day_use_until' => null,
            'early_departure_policy' => EarlyDeparturePolicy::ChargeFull,
            'min_rooms' => null,
            'max_rooms' => null,
            'group_rate_plan_id' => null,
            'needs_child_price_review' => false,
            'position' => 1,
            'archived_at' => null,
        ];
    }

    public function perGuest(): static
    {
        return $this->state(['pricing_basis' => PricingBasis::PerGuest]);
    }

    /** A 3 night package priced per guest. Zero nights makes a day package. */
    public function package(int $nights = 3, PackageUnit $unit = PackageUnit::PerGuest): static
    {
        return $this->state(['pricing_basis' => PricingBasis::Package, 'fixed_nights' => $nights, 'package_unit' => $unit]);
    }

    public function perBed(): static
    {
        return $this->state(['pricing_basis' => PricingBasis::PerBed]);
    }

    public function dayUse(int $minHours = 2, int $maxHours = 6, ?string $from = null, ?string $until = null): static
    {
        return $this->state([
            'pricing_basis' => PricingBasis::DayUse,
            'day_use_min_hours' => $minHours,
            'day_use_max_hours' => $maxHours,
            'day_use_from' => $from,
            'day_use_until' => $until,
        ]);
    }

    public function complimentary(): static
    {
        return $this->state(['is_complimentary' => true]);
    }

    public function derivedFrom(RatePlan $parent, RateDerivation $derivation, string $value): static
    {
        return $this->state([
            'property_id' => $parent->property_id,
            'pricing_basis' => $parent->pricing_basis,
            'parent_rate_plan_id' => $parent->id,
            'derivation' => $derivation,
            'derivation_value' => $value,
        ]);
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
