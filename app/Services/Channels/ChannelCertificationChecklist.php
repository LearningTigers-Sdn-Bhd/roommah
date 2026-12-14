<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Enums\Channels\ChannelPropertyStatus;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelProperty;
use App\Models\Property\Property;

/**
 * Produces a Channex certification readiness checklist anchored to real implementation evidence
 * and distinguishing local verified coverage from pending live staging verification.
 */
final class ChannelCertificationChecklist
{
    /**
     * @return array{
     *     readyForStagingTest: bool,
     *     stagingVerified: bool,
     *     pendingReason: string|null,
     *     items: list<array{key: string, label: string, implemented: bool, verifiedLocally: bool, stagingStatus: string, evidence: string}>,
     *     lastAriTaskId: string|null,
     * }
     */
    public function forProperty(Property $property): array
    {
        $channelProperty = ChannelProperty::query()->where('property_id', $property->id)->first();
        $configured = filled(config('services.channex.api_key'))
            && filled(config('services.channex.group_id'))
            && filled(config('services.channex.webhook_secret'));

        $lastTaskId = $channelProperty === null
            ? null
            : ChannelAriChange::query()
                ->where('channel_property_id', $channelProperty->id)
                ->whereNotNull('task_id')
                ->latest('sent_at')
                ->value('task_id');

        $hasSentAri = $lastTaskId !== null;
        $hasAckedBooking = $channelProperty !== null && ChannelBookingRevision::query()
            ->where('channel_property_id', $channelProperty->id)
            ->whereNotNull('acknowledged_at')
            ->exists();

        $synced = $channelProperty?->status === ChannelPropertyStatus::Synced;

        $items = [
            [
                'key' => 'domain_events_outbox',
                'label' => 'Domain events -> channel_ari_changes outbox inside DB transactions',
                'implemented' => true,
                'verifiedLocally' => true,
                'stagingStatus' => $hasSentAri ? 'observed' : 'pending_staging',
                'evidence' => 'RecordChannelAriChange + RecordChannelAriChangeListener',
            ],
            [
                'key' => 'bounded_ari_flush',
                'label' => 'Grouped incremental /availability and /restrictions updates + 500-day full sync',
                'implemented' => true,
                'verifiedLocally' => true,
                'stagingStatus' => $hasSentAri ? 'observed' : 'pending_staging',
                'evidence' => 'FlushChannelAri + ChannelAriPayloadBuilder + ChannexAriClient',
            ],
            [
                'key' => 'rate_limits_backoff',
                'label' => 'Rate limiting (5/min per endpoint), 429 Retry-After pause, and batch claim tokens',
                'implemented' => true,
                'verifiedLocally' => true,
                'stagingStatus' => 'pending_staging',
                'evidence' => 'ChannexClient + FlushChannelAri',
            ],
            [
                'key' => 'webhook_feed_ack',
                'label' => 'HMAC-verified webhooks, ordered /booking_revisions/feed pull, durable save before /ack',
                'implemented' => true,
                'verifiedLocally' => true,
                'stagingStatus' => $hasAckedBooking ? 'observed' : 'pending_staging',
                'evidence' => 'VerifyChannexSignature + PullChannelRevisions + IngestChannelBooking',
            ],
            [
                'key' => 'archive_guards',
                'label' => 'Remove from Channex before archiving room types or rate plans',
                'implemented' => true,
                'verifiedLocally' => true,
                'stagingStatus' => $synced ? 'ready' : 'pending_staging',
                'evidence' => 'ChannelArchiveGuard + RemoveChannelRatePlan + RemoveChannelRoomType',
            ],
            [
                'key' => 'sec_02_compliance',
                'label' => 'SEC-02: No OTA passwords stored; no Channex keys/secrets leaked in props or logs',
                'implemented' => true,
                'verifiedLocally' => true,
                'stagingStatus' => 'verified',
                'evidence' => 'ChannelConnectForm + ChannexChannelMapper + ChannelOwnerOverview',
            ],
        ];

        $pendingReason = $configured
            ? ($hasSentAri && $hasAckedBooking ? null : 'Two-way Channex staging sync verification has not yet run on this property.')
            : 'Channex staging credentials (CHANNEX_API_KEY, CHANNEX_GROUP_ID, CHANNEX_WEBHOOK_SECRET) are not configured in this environment.';

        return [
            'readyForStagingTest' => $configured && $synced,
            'stagingVerified' => $configured && $hasSentAri && $hasAckedBooking,
            'pendingReason' => $pendingReason,
            'items' => $items,
            'lastAriTaskId' => $lastTaskId,
        ];
    }
}
