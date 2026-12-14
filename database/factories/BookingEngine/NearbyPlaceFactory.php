<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Models\BookingEngine\NearbyPlace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NearbyPlace>
 */
final class NearbyPlaceFactory extends Factory
{
    protected $model = NearbyPlace::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();
        $latitude = fake()->latitude(2, 6);
        $longitude = fake()->longitude(100, 104);

        return [
            'name' => $name,
            'latitude' => (string) $latitude,
            'longitude' => (string) $longitude,
            'google_maps_url' => 'https://www.google.com/maps/place/'.rawurlencode($name),
            'fingerprint' => hash('sha256', $name.'|'.$latitude.'|'.$longitude),
            'status' => NearbyPlaceStatus::Approved,
            'created_by_property_id' => null,
        ];
    }
}
