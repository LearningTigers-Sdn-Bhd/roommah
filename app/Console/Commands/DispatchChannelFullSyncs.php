<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Channels\QueueChannelFullSync;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Features\ChannelManager;
use App\Models\Channels\ChannelProperty;
use Illuminate\Console\Command;
use Laravel\Pennant\Feature;

/**
 * Staggers nightly 500-day full syncs across synced properties with the channel manager enabled.
 */
final class DispatchChannelFullSyncs extends Command
{
    protected $signature = 'channels:full-sync';

    protected $description = 'Queue the daily 500-day full ARI sync for each synced channel property';

    public function handle(QueueChannelFullSync $queue): int
    {
        $delay = 0;

        ChannelProperty::query()
            ->with('property')
            ->where('status', ChannelPropertyStatus::Synced)
            ->orderBy('id')
            ->each(function (ChannelProperty $channelProperty) use ($queue, &$delay): void {
                if (! Feature::for($channelProperty->property)->active(ChannelManager::class)) {
                    return;
                }

                if ($queue($channelProperty, delaySeconds: $delay)->ok) {
                    $delay += 5;
                }
            });

        return self::SUCCESS;
    }
}
