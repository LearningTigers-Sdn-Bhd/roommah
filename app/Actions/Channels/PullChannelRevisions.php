<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Features\ChannelManager;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelProperty;
use App\Services\Channels\ChannelManagerDriver;
use Laravel\Pennant\Feature;

/**
 * Fetches unacknowledged booking revisions from the channel provider oldest-first,
 * persists each one cleanly, and ingests it while isolating individual revision failures.
 */
final class PullChannelRevisions
{
    private const int FAILURE_RETRY_SECONDS = 300;

    public function __construct(
        private ChannelManagerDriver $driver,
        private StoreChannelRevision $storeChannelRevision,
        private IngestChannelBooking $ingestChannelBooking,
    ) {}

    public function __invoke(ChannelProperty $channelProperty): ?int
    {
        $channelProperty->loadMissing('property');

        if (! Feature::for($channelProperty->property)->active(ChannelManager::class)) {
            return null;
        }

        try {
            $revisions = $this->driver->fetchRevisions($channelProperty->external_property_id);
        } catch (ChannexRetryLater $exception) {
            return $exception->retryAfter;
        } catch (ChannexRequestFailed) {
            return self::FAILURE_RETRY_SECONDS;
        }

        usort($revisions, static function (array $left, array $right): int {
            $leftTime = (string) ($left['inserted_at'] ?? $left['created_at'] ?? '');
            $rightTime = (string) ($right['inserted_at'] ?? $right['created_at'] ?? '');

            if ($leftTime === $rightTime) {
                return 0;
            }

            if ($leftTime === '') {
                return 1;
            }

            if ($rightTime === '') {
                return -1;
            }

            return strcmp($leftTime, $rightTime);
        });

        foreach ($revisions as $revision) {
            $stored = ($this->storeChannelRevision)($channelProperty, $revision);

            if ($stored !== null) {
                ($this->ingestChannelBooking)($stored);
            }
        }

        return null;
    }
}
