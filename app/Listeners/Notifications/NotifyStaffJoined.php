<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Enums\Staff\PermissionEnum;
use App\Events\Staff\StaffInvitationAccepted;
use App\Notifications\Notifications\StaffJoinedNotification;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Support\Facades\Notification;
use Throwable;

final class NotifyStaffJoined
{
    public function __construct(
        private readonly NotificationRecipients $recipients,
    ) {}

    public function handle(StaffInvitationAccepted $event): void
    {
        try {
            $recipients = $this->recipients->forPermission(
                $event->property,
                PermissionEnum::StaffManage,
                except: $event->user,
            );

            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send(
                $recipients,
                new StaffJoinedNotification($event->property, $event->user, $event->role),
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
