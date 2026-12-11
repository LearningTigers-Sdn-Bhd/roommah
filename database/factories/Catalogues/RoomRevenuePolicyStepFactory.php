<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomRevenuePolicyStep>
 */
final class RoomRevenuePolicyStepFactory extends Factory
{
    protected $model = RoomRevenuePolicyStep::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'room_revenue_policy_id' => RoomRevenuePolicy::factory(),
            'days_before' => 7,
            'amount' => null,
            'percent' => '50.00',
        ];
    }
}
