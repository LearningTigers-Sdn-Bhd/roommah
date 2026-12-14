<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\ChannelAlertData;
use App\Data\Channels\ChannelOtaRowData;
use App\Data\Channels\ChannelRevisionData;
use App\Data\Channels\ChannelStatusData;
use App\Data\Channels\ChannelSyncedRoomTypeData;
use App\Data\Channels\OtaChannelData;
use App\Enums\Channels\ChannelConnectionStatus;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Channels\OtaChannel;
use App\Models\Property\Property;

/**
 * Read-only summary for the admin Channels tab in a fixed query budget regardless of channel or mapping counts.
 */
final class ChannelOverview
{
    public function __construct(private ChannelSyncProgress $progress) {}

    /** @return list<OtaChannelData> */
    public function catalogue(): array
    {
        return array_values(OtaChannel::query()
            ->ordered()
            ->get()
            ->map(OtaChannelData::fromModel(...))
            ->all());
    }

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

        $countsByConnection = $connections->isEmpty()
            ? collect()
            : ChannelBookingRevision::query()
                ->whereIn('channel_connection_id', $connections->pluck('id'))
                ->where('superseded', false)
                ->whereNotNull('processed_at')
                ->where('created_at', '>=', now()->subDays(30))
                ->selectRaw('channel_connection_id, count(*) as total')
                ->groupBy('channel_connection_id')
                ->pluck('total', 'channel_connection_id');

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
                canImport: $connection?->status === ChannelConnectionStatus::Active && $channel->canImportFutureBookings(),
                bookings30d: $connection === null ? 0 : (int) ($countsByConnection->get($connection->id) ?? 0),
            );
        }

        return $rows;
    }

    /**
     * @return list<ChannelSyncedRoomTypeData>
     */
    public function synced(Property $property): array
    {
        $channelPropertyId = ChannelProperty::query()->where('property_id', $property->id)->value('id');

        if ($channelPropertyId === null) {
            return [];
        }

        $plans = ChannelRatePlanMapping::query()
            ->where('channel_property_id', $channelPropertyId)
            ->with('ratePlan')
            ->get()
            ->groupBy('room_type_id');

        $roomMappings = ChannelRoomTypeMapping::query()
            ->where('channel_property_id', $channelPropertyId)
            ->with('roomType')
            ->get()
            ->sortBy(static fn (ChannelRoomTypeMapping $mapping): int => $mapping->roomType->position);

        $synced = [];

        foreach ($roomMappings as $mapping) {
            $ratePlans = [];

            foreach ($plans->get($mapping->room_type_id) ?? [] as $plan) {
                $ratePlans[] = ['id' => $plan->id, 'name' => $plan->ratePlan->name];
            }

            $synced[] = ChannelSyncedRoomTypeData::fromMapping($mapping, $ratePlans);
        }

        return $synced;
    }

    /**
     * @return list<ChannelRevisionData>
     */
    public function failedBookings(Property $property): array
    {
        $channelPropertyId = ChannelProperty::query()->where('property_id', $property->id)->value('id');

        if ($channelPropertyId === null) {
            return [];
        }

        $revisions = ChannelBookingRevision::query()
            ->where('channel_property_id', $channelPropertyId)
            ->whereNull('acknowledged_at')
            ->where('superseded', false)
            ->where(static fn ($query) => $query->whereNotNull('error')->orWhereNotNull('processed_at'))
            ->with('reservation')
            ->oldest('id')
            ->get();

        $rows = [];

        foreach ($revisions as $revision) {
            $rows[] = ChannelRevisionData::fromModel($revision);
        }

        return $rows;
    }

    /**
     * @return list<ChannelAlertData>
     */
    public function alerts(Property $property): array
    {
        $channelPropertyId = ChannelProperty::query()->where('property_id', $property->id)->value('id');

        if ($channelPropertyId === null) {
            return [];
        }

        $alerts = ChannelAlert::query()
            ->where('channel_property_id', $channelPropertyId)
            ->open()
            ->latest('id')
            ->get();

        $rows = [];

        foreach ($alerts as $alert) {
            $rows[] = ChannelAlertData::fromModel($alert);
        }

        return $rows;
    }

    /**
     * @return list<ChannelRevisionData>
     */
    public function recentBookings(Property $property): array
    {
        $channelPropertyId = ChannelProperty::query()->where('property_id', $property->id)->value('id');

        if ($channelPropertyId === null) {
            return [];
        }

        $revisions = ChannelBookingRevision::query()
            ->where('channel_property_id', $channelPropertyId)
            ->where('superseded', false)
            ->with('reservation')
            ->latest('id')
            ->limit(20)
            ->get();

        $rows = [];

        foreach ($revisions as $revision) {
            $rows[] = ChannelRevisionData::fromModel($revision);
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
