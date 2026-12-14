<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\ChannelOwnerBookingData;
use App\Data\Channels\ChannelOwnerOtaData;
use App\Data\Channels\ChannelPreviewRowData;
use App\Enums\Channels\ChannelConnectionStatus;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Property\Property;

/**
 * Safe, read-only property-owner summary of connected OTAs, channel capability support, and saved
 * channel bookings in a fixed number of queries. Excludes all provider/Channex IDs, errors, and alerts.
 */
final class ChannelOwnerOverview
{
    public function __construct(private ChannelStructurePreview $preview) {}

    /**
     * @return array{
     *     channels: list<ChannelOwnerOtaData>,
     *     capabilities: list<ChannelPreviewRowData>,
     *     recentBookings: list<ChannelOwnerBookingData>,
     * }
     */
    public function forProperty(Property $property): array
    {
        $channelProperty = ChannelProperty::query()->where('property_id', $property->id)->first();
        $connections = $channelProperty === null
            ? collect()
            : ChannelConnection::query()
                ->where('channel_property_id', $channelProperty->id)
                ->with('otaChannel')
                ->orderBy('id')
                ->get();

        $counts30d = $connections->isEmpty()
            ? collect()
            : ChannelBookingRevision::query()
                ->whereIn('channel_connection_id', $connections->pluck('id'))
                ->where('superseded', false)
                ->whereNotNull('processed_at')
                ->whereNotNull('reservation_id')
                ->where('created_at', '>=', now()->subDays(30))
                ->selectRaw('channel_connection_id, count(*) as total')
                ->groupBy('channel_connection_id')
                ->pluck('total', 'channel_connection_id');

        $channels = [];

        foreach ($connections as $connection) {
            [$status, $label] = $this->ownerStatus($channelProperty, $connection);

            $channels[] = new ChannelOwnerOtaData(
                otaChannelId: $connection->ota_channel_id,
                name: $connection->otaChannel->name,
                status: $status,
                statusLabel: $label,
                since: $connection->activated_at?->toDateString(),
                bookings30d: (int) ($counts30d->get($connection->id) ?? 0),
            );
        }

        $structure = $this->preview->forProperty($property);
        $capabilities = array_map(
            static fn (ChannelStructurePair $pair): ChannelPreviewRowData => ChannelPreviewRowData::fromPair($pair),
            $structure->pairs,
        );

        $recentBookings = [];

        if ($channelProperty !== null) {
            $revisions = ChannelBookingRevision::query()
                ->where('channel_property_id', $channelProperty->id)
                ->where('superseded', false)
                ->whereNotNull('processed_at')
                ->whereNotNull('reservation_id')
                ->with('reservation')
                ->latest('id')
                ->limit(10)
                ->get();

            foreach ($revisions as $revision) {
                if ($revision->reservation !== null) {
                    $recentBookings[] = ChannelOwnerBookingData::fromModel($revision);
                }
            }
        }

        return [
            'channels' => $channels,
            'capabilities' => $capabilities,
            'recentBookings' => $recentBookings,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function ownerStatus(?ChannelProperty $channelProperty, ChannelConnection $connection): array
    {
        if ($connection->status === ChannelConnectionStatus::Paused
            || in_array($channelProperty?->status, [ChannelPropertyStatus::Paused, ChannelPropertyStatus::Error], true)) {
            return ['paused', (string) __('Paused by the team')];
        }

        if ($connection->status === ChannelConnectionStatus::Active) {
            return ['live', (string) __('Live')];
        }

        return ['connecting', (string) __('Being connected')];
    }
}
