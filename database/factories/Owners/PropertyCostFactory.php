<?php

declare(strict_types=1);

namespace Database\Factories\Owners;

use App\Enums\Owners\CostAllocation;
use App\Enums\Owners\CostRecurrence;
use App\Enums\Owners\CostScope;
use App\Enums\Owners\PropertyCostCategory;
use App\Models\Owners\PropertyCost;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyCost>
 */
final class PropertyCostFactory extends Factory
{
    protected $model = PropertyCost::class;

    /**
     * A one-off cost in March 2026 shared equally by every unit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->words(2, true),
            'category' => PropertyCostCategory::Utilities,
            'amount' => '100.00',
            'recurrence' => CostRecurrence::Once,
            'starts_on' => '2026-03-01',
            'ends_on' => null,
            'scope' => CostScope::AllUnits,
            'allocation' => CostAllocation::Equally,
        ];
    }

    public function monthly(string $from = '2026-03-01', ?string $until = null): static
    {
        return $this->state(fn (): array => ['recurrence' => CostRecurrence::Monthly, 'starts_on' => $from, 'ends_on' => $until]);
    }

    public function byNights(): static
    {
        return $this->state(fn (): array => ['allocation' => CostAllocation::ByNights]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
