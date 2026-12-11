<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\BusinessDates\PropertyWentLive;
use App\Notifications\Notifications\PropertyWentLiveNotification;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Support\Facades\Notification;
use Throwable;

final class NotifyPropertyWentLive
{
    public function __construct(
        private readonly NotificationRecipients $recipients,
    ) {}

    public function handle(PropertyWentLive $event): void
    {
        try {
            $recipients = $this->recipients->owners($event->property);

            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send(
                $recipients,
                new PropertyWentLiveNotification($event->property),
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
