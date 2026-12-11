<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Accounts\SignInEvent;
use Illuminate\Contracts\Session\Session;

final class RecordSignOut
{
    public function __invoke(Session $session): bool
    {
        $eventId = $session->pull(SignInEvent::SESSION_KEY);

        if (! is_int($eventId)) {
            return false;
        }

        return SignInEvent::query()
            ->whereKey($eventId)
            ->whereNull('signed_out_at')
            ->update(['signed_out_at' => now(), 'last_active_at' => now()]) > 0;
    }
}
