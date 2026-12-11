<?php

declare(strict_types=1);

namespace Database\Factories\BusinessDates;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessDate>
 */
final class BusinessDateFactory extends Factory
{
    protected $model = BusinessDate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'date' => now()->toDateString(),
            'status' => BusinessDateStatus::Open,
            'opened_at' => now(),
            'closed_at' => null,
            'closed_by' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => BusinessDateStatus::Closed,
            'closed_at' => now(),
        ]);
    }
}
