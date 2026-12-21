<?php

declare(strict_types=1);

namespace App\Listeners\Housekeeping;

use App\Enums\Notifications\NotificationType;
use App\Enums\Staff\PermissionEnum;
use App\Events\Housekeeping\HousekeepingRoomsFlagged;
use App\Models\Property\Property;
use App\Models\User;
use App\Notifications\Housekeeping\HousekeepingRoomsNotification;
use App\Services\Notifications\NotificationRecipients;
use App\Services\Staff\ActivePropertyStaff;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

final class NotifyHousekeepingRooms implements ShouldQueue
{
    public function __construct(
        private readonly NotificationRecipients $recipients,
        private readonly ActivePropertyStaff $staff,
    ) {}

    public function handle(HousekeepingRoomsFlagged $event): void
    {
        $property = Property::query()->find($event->propertyId);

        if ($property === null) {
            return;
        }

        // Nobody is told about their own action.
        $to = $event->type === NotificationType::RoomAssigned
            ? collect([$this->staff->find($property, (int) $event->assigneeId)])->filter()
            : $this->recipients->forPermission($property, PermissionEnum::RoomsBlock);

        Notification::send(
            $to->reject(static fn (User $user): bool => $user->id === $event->actorId),
            new HousekeepingRoomsNotification($event->type, $property, $event->roomNumbers),
        );
    }
}
