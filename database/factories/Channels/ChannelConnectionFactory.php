<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Enums\Channels\ChannelConnectionStatus;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\OtaChannel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelConnection>
 */
final class ChannelConnectionFactory extends Factory
{
    protected $model = ChannelConnection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_property_id' => ChannelProperty::factory(),
            'ota_channel_id' => OtaChannel::factory(),
            'external_channel_id' => fake()->unique()->uuid(),
            'settings' => ['hotel_id' => (string) fake()->numberBetween(100000, 9999999)],
            'unmapped_rate_plan_id' => null,
            'status' => ChannelConnectionStatus::Draft,
            'activated_at' => null,
            'last_error' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => ChannelConnectionStatus::Active, 'activated_at' => now()]);
    }

    public function mapped(): static
    {
        return $this->state(['status' => ChannelConnectionStatus::Mapped]);
    }
}
