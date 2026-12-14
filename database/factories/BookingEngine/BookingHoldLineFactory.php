<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Models\BookingEngine\BookingHold;
use App\Models\BookingEngine\BookingHoldLine;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingHoldLine>
 */
final class BookingHoldLineFactory extends Factory
{
    protected $model = BookingHoldLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_hold_id' => BookingHold::factory(),
            'room_type_id' => RoomType::factory(),
            'rate_plan_id' => RatePlan::factory(),
            'adults' => 2,
            'amount' => '432.00',
            'room_total' => '400.00',
            'position' => 0,
        ];
    }
}
