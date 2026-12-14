<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Features\ChannelManager;
use App\Jobs\Channels\AutoSyncChannelStructureJob;
use App\Models\Channels\ChannelProperty;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

/**
 * Debounces automatic structure re-syncs after staff edit room types or rate plans. Each change replaces the cache
 * token and schedules a delayed job so edits in a row collapse into one sync.
 */
final class ScheduleChannelStructureSync
{
    public const int WAIT_MINUTES = 2;

    public static function key(int $propertyId): string
    {
        return "channel-structure-auto-sync:{$propertyId}";
    }

    public function __invoke(int $propertyId): void
    {
        $channelProperty = ChannelProperty::query()
            ->with('property')
            ->where('property_id', $propertyId)
            ->first();

        if ($channelProperty === null || ! Feature::for($channelProperty->property)->active(ChannelManager::class)) {
            return;
        }

        $token = (string) Str::uuid();
        Cache::put(self::key($propertyId), $token, now()->addMinutes(self::WAIT_MINUTES + 30));

        AutoSyncChannelStructureJob::dispatch($propertyId, $token)
            ->delay(now()->addMinutes(self::WAIT_MINUTES))
            ->afterCommit();
    }
}
