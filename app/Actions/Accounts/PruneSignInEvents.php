<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Accounts\SignInEvent;

final class PruneSignInEvents
{
    public function __invoke(): int
    {
        return (int) SignInEvent::query()
            ->where('occurred_at', '<', now()->subDays(SignInEvent::RETENTION_DAYS))
            ->delete();
    }
}
