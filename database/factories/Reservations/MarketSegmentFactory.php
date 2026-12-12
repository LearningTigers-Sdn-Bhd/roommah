<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Models\Property\Property;
use App\Models\Reservations\MarketSegment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketSegment>
 */
final class MarketSegmentFactory extends Factory
{
    protected $model = MarketSegment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => 'Segment '.fake()->unique()->numberBetween(1000, 99999),
            'active' => true,
        ];
    }
}
