<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Models\Guests\Guest;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitGuest>
 */
final class UnitGuestFactory extends Factory
{
    protected $model = UnitGuest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_unit_id' => ReservationUnit::factory(),
            'guest_id' => function (array $attributes): int {
                $propertyId = ReservationUnit::query()->whereKey($attributes['reservation_unit_id'])->value('property_id');

                return Guest::factory()->create(['property_id' => $propertyId])->id;
            },
            'is_primary' => false,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn (): array => ['is_primary' => true]);
    }
}
