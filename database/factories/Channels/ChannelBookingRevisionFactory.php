<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Enums\Channels\RevisionKind;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelProperty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelBookingRevision>
 */
final class ChannelBookingRevisionFactory extends Factory
{
    protected $model = ChannelBookingRevision::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_property_id' => ChannelProperty::factory(),
            'channel_connection_id' => null,
            'external_booking_id' => (string) fake()->unique()->numberBetween(100000, 999999),
            'revision_id' => fake()->unique()->uuid(),
            'kind' => RevisionKind::New,
            'inserted_at' => now(),
            'payload' => [],
            'processed_at' => null,
            'acknowledged_at' => null,
            'superseded' => false,
            'reservation_id' => null,
            'error' => null,
        ];
    }
}
