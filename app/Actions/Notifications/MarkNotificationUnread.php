<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notifications\PropertyDatabaseNotification;

final class MarkNotificationUnread
{
    public function __invoke(PropertyDatabaseNotification $notification): bool
    {
        if ($notification->read_at === null) {
            return false;
        }

        $notification->forceFill(['read_at' => null])->save();

        return true;
    }
}
