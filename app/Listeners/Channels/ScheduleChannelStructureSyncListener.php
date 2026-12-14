<?php

declare(strict_types=1);

namespace App\Listeners\Channels;

use App\Actions\Channels\ScheduleChannelStructureSync;
use App\Events\Rates\RatePlanStructureChanged;
use App\Events\Rooms\RoomTypeStructureChanged;

/**
 * Queues a debounced structure sync when a room type or rate plan changes in a way Channex displays.
 */
final class ScheduleChannelStructureSyncListener
{
    public function __construct(private ScheduleChannelStructureSync $schedule) {}

    public function handle(RoomTypeStructureChanged|RatePlanStructureChanged $event): void
    {
        ($this->schedule)($event->propertyId);
    }
}
