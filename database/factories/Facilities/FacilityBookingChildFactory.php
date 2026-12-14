<?php

declare(strict_types=1);

namespace Database\Factories\Facilities;

use App\Models\Facilities\FacilityBooking;
use App\Models\Facilities\FacilityBookingChild;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityBookingChild>
 */
final class FacilityBookingChildFactory extends Factory
{
    protected $model = FacilityBookingChild::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['facility_booking_id' => FacilityBooking::factory(), 'age' => 8];
    }
}
