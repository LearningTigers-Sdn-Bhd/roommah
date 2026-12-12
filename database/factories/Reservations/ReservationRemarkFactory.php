<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Enums\Reservations\RemarkKind;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationRemark;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationRemark>
 */
final class ReservationRemarkFactory extends Factory
{
    protected $model = ReservationRemark::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'reservation_id' => Reservation::factory(),
            'kind' => RemarkKind::Dietary,
            'body' => 'Vegetarian meal requested',
        ];
    }
}
