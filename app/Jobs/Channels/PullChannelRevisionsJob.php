<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Actions\Channels\PullChannelRevisions;
use App\Models\Channels\ChannelProperty;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pulls unacknowledged booking revisions for one property, uniquely queued per channel property.
 */
final class PullChannelRevisionsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 60;

    public function __construct(public readonly int $channelPropertyId) {}

    public function uniqueId(): string
    {
        return (string) $this->channelPropertyId;
    }

    public function handle(PullChannelRevisions $pull): void
    {
        $channelProperty = ChannelProperty::query()->with('property')->find($this->channelPropertyId);

        if ($channelProperty === null) {
            return;
        }

        $delay = $pull($channelProperty);

        if ($delay !== null) {
            $this->release($delay);
        }
    }
}
