<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notifications\PropertyDatabaseNotification;

final class PruneNotifications
{
    public const int RETENTION_DAYS = 365;

    public function __invoke(): int
    {
        return PropertyDatabaseNotification::query()
            ->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->delete();
    }
}
