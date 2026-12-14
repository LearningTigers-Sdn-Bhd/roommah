<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelSyncState;
use App\Jobs\Channels\SyncChannelStructureJob;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelStructurePreview;
use App\Services\Channels\ChannelSyncProgress;

/**
 * Queue the structure sync of a property, so the admin's request returns at once. The sync can take minutes: one call
 * to Channex for the property, each room type and each rate plan. It refuses, without queueing, when Channex is not set
 * up, the preview is blocked, or a sync of the property is already waiting or running.
 */
final class StartChannelStructureSync
{
    public function __construct(
        private ChannelStructurePreview $preview,
        private ChannelSyncProgress $progress,
        private RecordChannelSyncProgress $recordProgress,
    ) {}

    public function __invoke(User $admin, Property $property): ChannelActionResult
    {
        if (blank(config('services.channex.api_key'))) {
            return ChannelActionResult::failed(__('Channex is not set up on this server.'));
        }

        if ($this->progress->isActive($property->id)) {
            return ChannelActionResult::failed(__('A sync of this property is already running.'));
        }

        $property->loadMissing('settings');
        $blocked = $this->preview->forProperty($property)->blockedReason;

        if ($blocked !== null) {
            return ChannelActionResult::failed($blocked);
        }

        ($this->recordProgress)($property->id, ChannelSyncState::Queued);
        SyncChannelStructureJob::dispatch($property->id, $admin->id);

        return ChannelActionResult::ok(__('The sync to Channex started. It runs in the background.'));
    }
}
