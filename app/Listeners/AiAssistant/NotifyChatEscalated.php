<?php

declare(strict_types=1);

namespace App\Listeners\AiAssistant;

use App\Enums\Staff\PermissionEnum;
use App\Events\AiAssistant\ChatEscalated;
use App\Models\Property\Property;
use App\Notifications\AiAssistant\ChatEscalatedNotification;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

final class NotifyChatEscalated implements ShouldQueue
{
    public function __construct(private readonly NotificationRecipients $recipients) {}

    public function handle(ChatEscalated $event): void
    {
        $property = Property::query()->find($event->propertyId);
        if ($property !== null) {
            Notification::send($this->recipients->forPermission($property, PermissionEnum::FrontDeskView), new ChatEscalatedNotification($event->propertyId, $event->threadId));
        }
    }
}
