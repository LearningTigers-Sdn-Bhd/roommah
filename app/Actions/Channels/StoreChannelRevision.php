<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\RevisionKind;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use Carbon\CarbonImmutable;
use Throwable;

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
        $kind = RevisionKind::tryFrom((string) ($revision['status'] ?? ''));

        if ($kind === null || blank($revision['id'] ?? null) || blank($revision['booking_id'] ?? null)) {
            return null;
        }

        $connectionId = filled($revision['channel_id'] ?? null)
            ? ChannelConnection::query()
                ->where('channel_property_id', $channelProperty->id)
                ->where('external_channel_id', (string) $revision['channel_id'])
                ->value('id')
            : null;

        return ChannelBookingRevision::query()->firstOrCreate(
            ['revision_id' => (string) $revision['id']],
            [
                'channel_property_id' => $channelProperty->id,
                'channel_connection_id' => $connectionId,
                'external_booking_id' => (string) $revision['booking_id'],
                'kind' => $kind,
                'inserted_at' => $this->parseInsertedAt($revision['inserted_at'] ?? $revision['created_at'] ?? null),
                'payload' => $revision,
            ],
        );
    }

    private function parseInsertedAt(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
