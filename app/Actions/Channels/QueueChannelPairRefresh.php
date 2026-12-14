<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\AriChangeKind;
use App\Jobs\Channels\FlushChannelAriJob;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelProperty;
use App\Services\Channels\ChannelAriWindow;

/**
 * Queues 500-day rate lines for pairs that were added or whose Channex sell mode or external id changed after a
 * structure re-sync, because new Channex rate plan options start at rate 0 until prices arrive.
 */
final class QueueChannelPairRefresh
{
    public function __construct(private ChannelAriWindow $window) {}

    /**
     * @param  list<array{0: int, 1: int}>  $pairs  `[roomTypeId, ratePlanId]`
     */
    public function __invoke(ChannelProperty $channelProperty, array $pairs): void
    {
        if ($pairs === []) {
            return;
        }

        $channelProperty->loadMissing('property.settings');
        [$first, $last] = $this->window->forProperty($channelProperty->property);

        foreach ($pairs as [$roomTypeId, $ratePlanId]) {
            ChannelAriChange::query()->create([
                'channel_property_id' => $channelProperty->id,
                'room_type_id' => $roomTypeId,
                'rate_plan_id' => $ratePlanId,
                'kind' => AriChangeKind::Rates,
                'date_from' => $first->toDateString(),
                'date_to' => $last->toDateString(),
            ]);
        }

        FlushChannelAriJob::dispatch($channelProperty->id)
            ->delay(now()->addSeconds(random_int(10, 30)))
            ->afterCommit();
    }
}
