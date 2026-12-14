<?php

declare(strict_types=1);

namespace Database\Factories\Transportation;

use App\Enums\Transportation\TransportDirection;
use App\Models\Property\Property;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransportDeparture> */
final class TransportDepartureFactory extends Factory
{
    protected $model = TransportDeparture::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'transport_route_id' => fn (array $attributes): int => TransportRoute::factory()->boat()->create(['property_id' => $attributes['property_id']])->id,
            'direction' => TransportDirection::In,
            'leaves_at' => '09:00:00',
            'arrives_at' => '09:45:00',
            'pickup_point' => null,
            'seats' => 20,
            'charge_item_id' => null,
            'default_vehicle_id' => null,
            'active' => true,
        ];
    }

    public function out(): static
    {
        return $this->state(['direction' => TransportDirection::Out]);
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
