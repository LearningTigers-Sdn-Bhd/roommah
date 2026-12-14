<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Property\Property;

/**
 * Answers 404 for a channel row of another property, so an id from the URL can never cross the property boundary.
 */
final class ChannelAccess
{
    public function forProperty(Property $property): ?ChannelProperty
    {
        $channel = ChannelProperty::query()->where('property_id', $property->id)->first();

        return $channel?->setRelation('property', $property);
    }

    public function forWebhook(string $externalPropertyId): ?ChannelProperty
    {
        return ChannelProperty::query()
            ->with('property')
            ->where('external_property_id', $externalPropertyId)
            ->first();
    }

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

    public function alert(Property $property, ChannelAlert $alert): void
    {
        abort_unless(
            ChannelAlert::query()
                ->whereKey($alert->id)
                ->whereHas('channelProperty', static fn ($query) => $query->where('property_id', $property->id))
                ->exists(),
            404,
        );
    }

    public function revision(Property $property, ChannelBookingRevision $revision): void
    {
        abort_unless(
            ChannelBookingRevision::query()
                ->whereKey($revision->id)
                ->whereHas('channelProperty', static fn ($query) => $query->where('property_id', $property->id))
                ->exists(),
            404,
        );
    }
}
