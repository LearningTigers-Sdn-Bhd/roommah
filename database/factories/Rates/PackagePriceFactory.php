<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Models\Property\Property;
use App\Models\Rates\PackagePrice;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PackagePrice>
 */
final class PackagePriceFactory extends Factory
{
    protected $model = PackagePrice::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'rate_plan_id' => fn (array $attributes): int => RatePlan::factory()->package()->create(['property_id' => $attributes['property_id']])->id,
            'room_type_id' => fn (array $attributes): int => RoomType::factory()->create(['property_id' => $attributes['property_id']])->id,
            'arrival_from' => '2026-12-01',
            'arrival_to' => '2026-12-31',
            'min_pax' => null,
            'max_pax' => null,
            'min_guests' => null,
            'amount' => '600.00',
        ];
    }
}
