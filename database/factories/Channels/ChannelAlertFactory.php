<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Enums\Channels\ChannelAlertEvent;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelProperty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelAlert>
 */
final class ChannelAlertFactory extends Factory
{
    protected $model = ChannelAlert::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_property_id' => ChannelProperty::factory(),
            'event' => ChannelAlertEvent::NonAckedBooking,
            'external_booking_id' => (string) fake()->numberBetween(100000, 999999),
            'revision_id' => null,
            'payload' => [],
            'resolved_at' => null,
        ];
    }
}
