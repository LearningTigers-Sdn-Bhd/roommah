<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\RevisionKind;
use App\Integrations\Channex\ChannexPayload;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;

/**
 * Persists one revision from the Channex feed. Duplicate `revision_id` rows return the existing row unchanged.
 * Unknown revision kinds are left unstored so they remain unacknowledged at the provider.
 */
final class StoreChannelRevision
{
    /**
     * @param  array<string, mixed>  $revision
     */
    public function __invoke(ChannelProperty $channelProperty, array $revision): ?ChannelBookingRevision
    {
        $kind = is_string($revision['status'] ?? null) ? RevisionKind::tryFrom($revision['status']) : null;
        $id = $revision['id'] ?? null;
        $bookingId = $revision['booking_id'] ?? null;

        if ($kind === null
            || ! is_string($id) || blank($id) || strlen($id) > 40
            || ! is_string($bookingId) || blank($bookingId) || strlen($bookingId) > 40
            || ($revision['property_id'] ?? $channelProperty->external_property_id) !== $channelProperty->external_property_id) {
            return null;
        }

        $connectionId = filled($revision['channel_id'] ?? null)
            ? ChannelConnection::query()
                ->where('channel_property_id', $channelProperty->id)
                ->where('external_channel_id', (string) $revision['channel_id'])
                ->value('id')
            : null;

        $stored = ChannelBookingRevision::query()->firstOrCreate(
            ['revision_id' => $id],
            [
                'channel_property_id' => $channelProperty->id,
                'channel_connection_id' => $connectionId,
                'external_booking_id' => $bookingId,
                'kind' => $kind,
                'inserted_at' => ChannexPayload::insertedAt($revision),
                'payload' => ChannexPayload::forStorage($revision),
            ],
        );

        return $stored->channel_property_id === $channelProperty->id && $stored->external_booking_id === $bookingId
            ? $stored
            : null;
    }
}
