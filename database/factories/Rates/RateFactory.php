<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rate>
 */
final class RateFactory extends Factory
{
    protected $model = Rate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'rate_plan_id' => RatePlan::factory(),
            'room_type_id' => RoomType::factory(),
            'date' => '2026-10-05',
            'amount' => '150.00',
            'min_stay' => null,
            'max_stay' => null,
            'closed_to_arrival' => false,
            'closed_to_departure' => false,
            'stop_sell' => false,
        ];
    }

    public function forPlanAndRoom(RatePlan $plan, RoomType $roomType): static
    {
        return $this->state([
            'property_id' => $plan->property_id,
            'rate_plan_id' => $plan->id,
            'room_type_id' => $roomType->id,
        ]);
    }

    public function stopSell(): static
    {
        return $this->state(['stop_sell' => true]);
    }

    public function restrictionOnly(): static
    {
        return $this->state(['amount' => null]);
    }
}
