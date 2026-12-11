<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;
use App\Services\Notifications\NotificationInbox;

final class MarkAllNotificationsRead
{
    public function __construct(
        private readonly NotificationInbox $inbox,
    ) {}

    public function __invoke(User $user): int
    {
        return $this->inbox->visible($user)
            ->reorder()
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
