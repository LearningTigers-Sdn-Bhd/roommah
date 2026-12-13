<?php

declare(strict_types=1);

namespace App\Listeners\GuestRequests;

use App\Events\GuestRequests\GuestRequestAssigned;
use App\Notifications\GuestRequests\GuestRequestAssignedNotification;

final class NotifyGuestRequestAssignee
{
    public function handle(GuestRequestAssigned $event): void
    {
        if ($event->assignee->id === $event->actor->id) {
            return;
        }

        $request = $event->guestRequest;
        $request->loadMissing('room:id,number');

        $event->assignee->notify(new GuestRequestAssignedNotification(
            propertyId: $request->property_id,
            guestRequestId: $request->id,
            type: $request->type->value,
            roomNumber: $request->room?->number,
        ));
    }
}
