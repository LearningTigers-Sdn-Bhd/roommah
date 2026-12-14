<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Actions\Channels\FlushChannelAri;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelProperty;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Flushes waiting ARI outbox lines for one Channex property. Unique while waiting so rapid changes merge into one
 * flush; re-dispatches itself if new changes arrived while delivery was in flight or Channex asked to wait.
 */
final class FlushChannelAriJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $tries = 1;

    public function __construct(
        public readonly int $channelPropertyId,
        public readonly bool $full = false,
    ) {}

    public function uniqueId(): string
    {
        return "channel-ari:{$this->channelPropertyId}:".($this->full ? 'full' : 'changes');
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("channel-ari-flush:{$this->channelPropertyId}"))->releaseAfter(30)->expireAfter(600)];
    }

    public function handle(FlushChannelAri $flush): void
    {
        $channelProperty = ChannelProperty::query()->find($this->channelPropertyId);

        if ($channelProperty === null) {
            return;
        }

        $retryAfter = $flush($channelProperty, $this->full);

        if ($retryAfter !== null) {
            self::dispatch($this->channelPropertyId, $this->full)->delay(now()->addSeconds($retryAfter));

            return;
        }

        $waiting = ChannelAriChange::query()
            ->where('channel_property_id', $this->channelPropertyId)
            ->waiting()
            ->whereNull('last_error')
            ->exists();

        if ($waiting && ! $this->full) {
            self::dispatch($this->channelPropertyId)->delay(now()->addSeconds(random_int(10, 30)));
        }
    }
}
