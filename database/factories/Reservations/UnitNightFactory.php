<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitNight>
 */
final class UnitNightFactory extends Factory
{
    protected $model = UnitNight::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_unit_id' => ReservationUnit::factory(),
            'date' => '2026-12-12',
            'rate_plan_id' => fn (array $attributes): int => ReservationUnit::query()->whereKey($attributes['reservation_unit_id'])->value('rate_plan_id'),
            'room_id' => null,
            'bed_id' => null,
            'base_amount' => '200.00',
            'extra_amount' => '0.00',
            'supplement_amount' => '0.00',
            'discount_amount' => '0.00',
            'override_amount' => null,
            'amount' => '200.00',
        ];
    }
}
