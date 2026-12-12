<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationUnit>
 */
final class ReservationUnitFactory extends Factory
{
    protected $model = ReservationUnit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => fn (array $attributes): int => is_int($attributes['reservation_id'] ?? null)
                ? (int) Reservation::query()->whereKey($attributes['reservation_id'])->value('property_id')
                : Property::factory()->create()->id,
            'reservation_id' => fn (array $attributes): int => Reservation::factory()->create(['property_id' => $attributes['property_id']])->id,
            'room_type_id' => fn (array $attributes): int => RoomType::factory()->create(['property_id' => $attributes['property_id']])->id,
            'whole_room_id' => null,
            'rate_plan_id' => fn (array $attributes): int => RatePlan::factory()->create(['property_id' => $attributes['property_id']])->id,
            'arrival_date' => '2026-12-12',
            'departure_date' => '2026-12-14',
            'arrival_time' => '15:00:00',
            'departure_time' => '11:00:00',
            'adults' => 2,
            'children' => 0,
            'status' => UnitStatus::Confirmed,
            'stay_type' => StayType::Overnight,
            'discount_id' => null,
            'late_arrival_expected' => false,
            'checked_in_at' => null,
            'checked_out_at' => null,
        ];
    }

    public function checkedIn(): static
    {
        return $this->state(fn (): array => [
            'status' => UnitStatus::CheckedIn,
            'checked_in_at' => now(),
            'checked_out_at' => null,
        ]);
    }

    public function checkedOut(): static
    {
        return $this->state(fn (): array => [
            'status' => UnitStatus::CheckedOut,
            'checked_in_at' => now()->subDay(),
            'checked_out_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => UnitStatus::Cancelled,
            'checked_out_at' => null,
        ]);
    }

    public function noShow(): static
    {
        return $this->state(fn (): array => [
            'status' => UnitStatus::NoShow,
            'checked_out_at' => null,
        ]);
    }

    public function dayUse(string $date = '2026-12-12'): static
    {
        return $this->state(fn (): array => [
            'stay_type' => StayType::DayUse,
            'arrival_date' => $date,
            'departure_date' => $date,
            'arrival_time' => '10:00:00',
            'departure_time' => '14:00:00',
        ]);
    }
}
