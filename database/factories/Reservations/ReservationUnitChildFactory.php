<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitChild;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationUnitChild>
 */
final class ReservationUnitChildFactory extends Factory
{
    protected $model = ReservationUnitChild::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_unit_id' => ReservationUnit::factory(),
            'age' => fake()->numberBetween(1, 12),
        ];
    }
}
