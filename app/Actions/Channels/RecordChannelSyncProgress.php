<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelSyncState;
use App\Services\Channels\ChannelSyncProgress;
use Illuminate\Support\Facades\Cache;

/**
 * Reports a step of the background structure sync to the cache, so the Channels tab can poll it.
 */
final class RecordChannelSyncProgress
{
    public function __invoke(int $propertyId, ChannelSyncState $state, int $done = 0, int $total = 0, ?string $message = null): void
    {
        Cache::put(ChannelSyncProgress::key($propertyId), [
            'state' => $state->value,
            'done' => $done,
            'total' => $total,
            'message' => $message,
            'updated_at' => now()->toIso8601String(),
        ], now()->addMinutes(ChannelSyncProgress::TTL_MINUTES));
    }
}
