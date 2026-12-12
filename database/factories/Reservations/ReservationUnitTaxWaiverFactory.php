<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Enums\Reservations\TaxWaiverReason;
use App\Models\Catalogues\Tax;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationUnitTaxWaiver>
 */
final class ReservationUnitTaxWaiverFactory extends Factory
{
    protected $model = ReservationUnitTaxWaiver::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_unit_id' => ReservationUnit::factory(),
            'property_id' => fn (array $attributes): int => ReservationUnit::query()->whereKey($attributes['reservation_unit_id'])->value('property_id'),
            'tax_id' => fn (array $attributes): int => Tax::factory()->create(['property_id' => $attributes['property_id']])->id,
            'reason' => TaxWaiverReason::PaidElsewhere,
            'paid_to' => 'Booking.com',
            'reference' => 'OTA-'.fake()->unique()->numerify('######'),
            'user_id' => User::factory(),
        ];
    }

    public function guestReceipt(): static
    {
        return $this->state(fn (): array => [
            'reason' => TaxWaiverReason::GuestReceipt,
            'paid_to' => null,
        ]);
    }
}
