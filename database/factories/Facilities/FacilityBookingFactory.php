<?php

declare(strict_types=1);

namespace Database\Factories\Facilities;

use App\Enums\Facilities\FacilityBookingStatus;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Reservations\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityBooking>
 */
final class FacilityBookingFactory extends Factory
{
    protected $model = FacilityBooking::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => fn (array $attributes): int => is_int($attributes['reservation_id'] ?? null)
                ? (int) Reservation::query()->whereKey($attributes['reservation_id'])->value('property_id')
                : (int) Facility::factory()->create()->property_id,
            'reservation_id' => fn (array $attributes): int => Reservation::factory()->create(['property_id' => $attributes['property_id']])->id,
            'reservation_unit_id' => null,
            'facility_id' => fn (array $attributes): int => Facility::factory()->create(['property_id' => $attributes['property_id']])->id,
            'folio_id' => fn (array $attributes): int => Folio::factory()->create([
                'property_id' => $attributes['property_id'], 'reservation_id' => $attributes['reservation_id'],
            ])->id,
            'tour_rate_plan_id' => null,
            'booking_date' => '2026-12-15',
            'starts_at' => '09:00:00',
            'ends_at' => '12:00:00',
            'quantity' => 1,
            'children' => 0,
            'private' => false,
            'included_in_package' => false,
            'unit_amount' => '1500.00',
            'booked_by' => fn (array $attributes) => Facility::query()->whereKey($attributes['facility_id'])->value('booked_by'),
            'rate_basis' => fn (array $attributes) => Facility::query()->whereKey($attributes['facility_id'])->value('rate_basis'),
            'status' => FacilityBookingStatus::Confirmed,
            'notes' => null,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => FacilityBookingStatus::Cancelled, 'cancelled_at' => now()]);
    }
}
