<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelOtaMapping;
use App\Models\Channels\ChannelRatePlanMapping;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelOtaMapping>
 */
final class ChannelOtaMappingFactory extends Factory
{
    protected $model = ChannelOtaMapping::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_connection_id' => ChannelConnection::factory(),
            'channel_rate_plan_mapping_id' => ChannelRatePlanMapping::factory(),
            'occupancy' => 2,
            'ota_room_code' => (string) fake()->numberBetween(1000, 9999),
            'ota_rate_code' => (string) fake()->numberBetween(1000, 9999),
            'is_primary' => true,
            'rate_type' => null,
        ];
    }
}
