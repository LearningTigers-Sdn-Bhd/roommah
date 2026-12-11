<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Notifications\Notifications\PropertyNotification;
use App\Notifications\Staff\StaffInvitationNotification;
use App\Services\Notifications\MailSendTracker;
use Illuminate\Notifications\Events\NotificationSending;

final class TrackNotificationMailSending
{
    public function __construct(
        private readonly MailSendTracker $tracker,
    ) {}

    public function handle(NotificationSending $event): void
    {
        if ($event->channel !== 'mail') {
            return;
        }

        $propertyId = match (true) {
            $event->notification instanceof PropertyNotification => $event->notification->propertyId,
            $event->notification instanceof StaffInvitationNotification => $event->notification->invitation->property_id,
            default => null,
        };

        $this->tracker->rememberNotification($event->notification::class, $propertyId);
    }
}
