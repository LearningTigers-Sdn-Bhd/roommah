<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\ReservationStatus;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Reservation>
 */
final class ReservationFactory extends Factory
{
    protected $model = Reservation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'reference' => 'RES-'.fake()->unique()->numerify('######'),
            'short_code' => mb_strtoupper(Str::random(6)),
            'status' => ReservationStatus::Confirmed,
            'booker_guest_id' => fn (array $attributes): int => Guest::factory()->create(['property_id' => $attributes['property_id']])->id,
            'company_id' => null,
            'group_name' => null,
            'billing_mode' => BillingMode::MasterPays,
            'collected_taxes_payer' => null,
            'booking_source_id' => fn (array $attributes): int => BookingSource::factory()->create(['property_id' => $attributes['property_id']])->id,
            'sales_person_id' => null,
            'market_segment_id' => null,
            'external_reference' => null,
            'notes' => null,
            'created_by' => User::factory(),
            'cancellation_requested_at' => null,
            'cancellation_requested_by' => null,
        ];
    }
}
