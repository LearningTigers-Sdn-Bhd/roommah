<?php

declare(strict_types=1);

namespace App\Listeners\GuestRequests;

use App\Enums\Staff\PermissionEnum;
use App\Events\GuestRequests\GuestRequestReceived;
use App\Models\Property\Property;
use App\Notifications\GuestRequests\GuestRequestReceivedNotification;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

final class NotifyGuestRequestReceived implements ShouldQueue
{
    public function __construct(private readonly NotificationRecipients $recipients) {}

    public function handle(GuestRequestReceived $event): void
    {
        $property = Property::query()->find($event->propertyId);
        if ($property !== null) {
            Notification::send(
                $this->recipients->forPermission($property, PermissionEnum::GuestRequestsView),
                new GuestRequestReceivedNotification($property, $event->roomNumber),
            );
        }
    }
}
