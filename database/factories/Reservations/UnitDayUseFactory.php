<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitDayUse>
 */
final class UnitDayUseFactory extends Factory
{
    protected $model = UnitDayUse::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_unit_id' => ReservationUnit::factory()->dayUse(),
            'date' => '2026-12-12',
            'room_id' => null,
            'starts_at' => '10:00:00',
            'ends_at' => '14:00:00',
            'hours' => 4,
            'amount' => '120.00',
            'override_amount' => null,
            'released_at' => null,
            'vacated_at' => null,
        ];
    }
}
