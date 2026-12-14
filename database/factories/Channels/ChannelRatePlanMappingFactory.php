<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Enums\Channels\ChannelSellMode;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelRatePlanMapping>
 */
final class ChannelRatePlanMappingFactory extends Factory
{
    protected $model = ChannelRatePlanMapping::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_property_id' => ChannelProperty::factory(),
            'rate_plan_id' => RatePlan::factory(),
            'room_type_id' => RoomType::factory(),
            'external_rate_plan_id' => fake()->unique()->uuid(),
            'sell_mode' => ChannelSellMode::PerRoom,
        ];
    }
}
