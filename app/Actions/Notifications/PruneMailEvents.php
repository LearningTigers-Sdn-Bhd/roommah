<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notifications\MailEvent;

final class PruneMailEvents
{
    public function __invoke(): int
    {
        return MailEvent::query()
            ->where('sent_at', '<', now()->subDays(MailEvent::RETENTION_DAYS))
            ->delete();
    }
}
