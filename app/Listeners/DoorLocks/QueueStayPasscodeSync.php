<?php

declare(strict_types=1);

namespace App\Listeners\DoorLocks;

use App\Events\FrontDesk\StayCancelled;
use App\Events\FrontDesk\StayCheckedIn;
use App\Events\FrontDesk\StayCheckedOut;
use App\Events\FrontDesk\StayCheckInUndone;
use App\Events\FrontDesk\StayDatesChanged;
use App\Events\FrontDesk\StayNoShow;
use App\Events\FrontDesk\StayRoomChanged;
use App\Jobs\DoorLocks\SyncStayPasscodesJob;
use App\Models\DoorLocks\DoorLockConnection;

final class QueueStayPasscodeSync
{
    public function handle(StayCheckedIn|StayRoomChanged|StayDatesChanged|StayCheckedOut|StayCheckInUndone|StayCancelled|StayNoShow $event): void
    {
        if (DoorLockConnection::query()->where('property_id', $event->propertyId)->exists()) {
            SyncStayPasscodesJob::dispatch($event->propertyId, $event->reservationUnitId);
        }
    }
}
