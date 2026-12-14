<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Enums\BookingEngine\BookingClientType;
use App\Models\BookingEngine\BookingClient;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingClient>
 */
final class BookingClientFactory extends Factory
{
    protected $model = BookingClient::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => BookingClientType::Microsite,
            'property_id' => null,
            'name' => 'Microsite',
            'last_used_at' => null,
            'revoked_at' => null,
        ];
    }

    public function apiOnly(?Property $property = null): static
    {
        return $this->state(fn (): array => [
            'type' => BookingClientType::ApiOnly,
            'property_id' => $property === null ? Property::factory() : $property->id,
            'name' => 'Owner website',
        ]);
    }
}
