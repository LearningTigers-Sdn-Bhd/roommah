<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Accounts\SignInEvent;
use Illuminate\Contracts\Session\Session;

final class TouchSignInSession
{
    public const int EVERY_SECONDS = 60;

    public const string TOUCHED_AT_KEY = 'sign_in_log.touched_at';

    public function __invoke(Session $session): bool
    {
        $eventId = $session->get(SignInEvent::SESSION_KEY);

        if (! is_int($eventId) || (int) $session->get(self::TOUCHED_AT_KEY, 0) > now()->subSeconds(self::EVERY_SECONDS)->getTimestamp()) {
            return false;
        }

        $session->put(self::TOUCHED_AT_KEY, now()->getTimestamp());

        return SignInEvent::query()
            ->whereKey($eventId)
            ->whereNull('signed_out_at')
            ->update(['last_active_at' => now()]) > 0;
    }
}
