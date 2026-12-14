<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Channels\ChannelPropertyStatus;
use App\Jobs\Channels\PullChannelRevisionsJob;
use App\Models\Channels\ChannelProperty;
use Illuminate\Console\Command;

/**
 * Dispatches fallback revision-feed pulls for every active synced channel property.
 */
final class DispatchChannelRevisionPulls extends Command
{
    protected $signature = 'channels:pull-revisions';

    protected $description = 'Queue a booking revision feed pull for every synced property';

    public function handle(): int
    {
        $ids = ChannelProperty::query()
            ->where('status', ChannelPropertyStatus::Synced)
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            PullChannelRevisionsJob::dispatch((int) $id);
        }

        return self::SUCCESS;
    }
}
