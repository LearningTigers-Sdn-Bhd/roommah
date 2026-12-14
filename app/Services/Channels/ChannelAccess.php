<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Property\Property;

/**
 * Answers 404 for a channel row of another property, so an id from the URL can never cross the property boundary.
 */
final class ChannelAccess
{
    public function connection(Property $property, ChannelConnection $connection): void
    {
        abort_unless(
            ChannelConnection::query()
                ->whereKey($connection->id)
                ->whereHas('channelProperty', static fn ($query) => $query->where('property_id', $property->id))
                ->exists(),
            404,
        );
    }

    public function ratePlanMapping(ChannelConnection $connection, ChannelRatePlanMapping $mapping): void
    {
        abort_unless($mapping->channel_property_id === $connection->channel_property_id, 404);
    }

    public function roomTypeMapping(ChannelConnection $connection, ChannelRoomTypeMapping $mapping): void
    {
        abort_unless($mapping->channel_property_id === $connection->channel_property_id, 404);
    }
}
