<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelPropertyStatus;
use App\Jobs\Channels\FlushChannelAriJob;
use App\Models\Channels\ChannelProperty;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;

/**
 * Queues the 500-day full sync (one `/availability` and one `/restrictions` call). Enforces Channex's once-per-day
 * rule for admin refreshes (24h) and skips properties already full-synced within 12h on nightly runs.
 */
final class QueueChannelFullSync
{
    public const int ADMIN_INTERVAL_HOURS = 24;

    public const int NIGHTLY_INTERVAL_HOURS = 12;

    public function __invoke(ChannelProperty $channelProperty, ?User $admin = null, int $delaySeconds = 0): ChannelActionResult
    {
        if ($channelProperty->status !== ChannelPropertyStatus::Synced) {
            return ChannelActionResult::failed(__('Sync the structure to Channex first.'));
        }

        $hours = $admin === null ? self::NIGHTLY_INTERVAL_HOURS : self::ADMIN_INTERVAL_HOURS;

        if ($channelProperty->full_synced_at?->gt(now()->subHours($hours))) {
            return ChannelActionResult::failed(__('A full refresh ran less than :hours hours ago. Channex allows one a day.', ['hours' => $hours]));
        }

        FlushChannelAriJob::dispatch($channelProperty->id, true)->delay(now()->addSeconds($delaySeconds));

        if ($admin !== null) {
            activity()
                ->performedOn($channelProperty->property)
                ->causedBy($admin)
                ->event('channel.full_refresh_queued')
                ->withProperties(['property_id' => $channelProperty->property_id])
                ->log('Full refresh to Channex queued');
        }

        return ChannelActionResult::ok(__('Full refresh queued. The next 500 days are sent in a moment.'));
    }
}
