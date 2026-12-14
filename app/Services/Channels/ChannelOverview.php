<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\ChannelOtaRowData;
use App\Data\Channels\ChannelStatusData;
use App\Enums\Channels\ChannelConnectionStatus;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\OtaChannel;
use App\Models\Property\Property;

/**
 * The read-only picture of the admin Channels tab: the Channex status, the sync progress and the OTA rows. A fixed
 * number of queries, whatever the number of channels.
 */
final class ChannelOverview
{
    public function __construct(private ChannelSyncProgress $progress) {}

    public function status(Property $property): ChannelStatusData
    {
        $channelProperty = ChannelProperty::query()->where('property_id', $property->id)->first();
        $progress = $this->progress->forProperty($property->id);
        $waiting = $channelProperty === null
            ? 0
            : ChannelAriChange::query()->where('channel_property_id', $channelProperty->id)->waiting()->count();

        return new ChannelStatusData(
            configured: filled(config('services.channex.api_key')),
            status: ($channelProperty->status ?? ChannelPropertyStatus::NotSynced)->value,
            statusLabel: ($channelProperty->status ?? ChannelPropertyStatus::NotSynced)->label(),
            externalPropertyId: $channelProperty?->external_property_id,
            pausedUntil: $channelProperty?->paused_until?->toIso8601String(),
            structureSyncedAt: $channelProperty?->structure_synced_at?->toIso8601String(),
            changesSentAt: $channelProperty?->changes_sent_at?->toIso8601String(),
            fullSyncedAt: $channelProperty?->full_synced_at?->toIso8601String(),
            lastError: $channelProperty?->last_error,
            waitingChanges: $waiting,
            syncState: $progress['state']->value,
            syncDone: $progress['done'],
            syncTotal: $progress['total'],
            syncMessage: $progress['message'],
            syncWaiting: $this->progress->isWaiting($property->id),
        );
    }

    /**
     * @return list<ChannelOtaRowData>
     */
    public function otaRows(Property $property): array
    {
        $connections = ChannelConnection::query()
            ->whereHas('channelProperty', static fn ($query) => $query->where('property_id', $property->id))
            ->get()
            ->keyBy('ota_channel_id');
        $rows = [];

        foreach (OtaChannel::query()->orderBy('sort_order')->orderBy('id')->get() as $channel) {
            /** @var ChannelConnection|null $connection */
            $connection = $connections->get($channel->id);

            if (! $channel->is_active && $connection === null) {
                continue;
            }

            $rows[] = new ChannelOtaRowData(
                otaChannelId: $channel->id,
                name: $channel->name,
                channexCode: $channel->channex_code,
                isConnectable: $channel->isConnectable(),
                note: $this->note($channel),
                connectionId: $connection?->id,
                status: $connection?->status->value,
                statusLabel: $connection?->status->label(),
                hotelId: $connection?->hotelId(),
                lastError: $connection?->last_error,
                canActivate: $connection?->status === ChannelConnectionStatus::Mapped,
                canPause: $connection?->status === ChannelConnectionStatus::Active,
                canResume: $connection?->status === ChannelConnectionStatus::Paused,
                canConnect: $connection === null && $channel->isConnectable(),
            );
        }

        return $rows;
    }

    private function note(OtaChannel $channel): ?string
    {
        return match (true) {
            $channel->code === 'airbnb' => (string) __('Connect in Channex by hand (coming later)'),
            $channel->channex_code === null && ! $channel->is_other => (string) __('No Channex adapter. Connect in Channex by hand.'),
            default => null,
        };
    }
}
