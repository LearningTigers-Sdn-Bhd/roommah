<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\User;

final class AdminTwoFactor
{
    /** The switch (D-052). Off by default: admins are only reminded. */
    public function isRequired(): bool
    {
        return (bool) config('platform.require_admin_two_factor', false);
    }

    public function isMissingFor(?User $user): bool
    {
        return $user instanceof User
            && $user->isPlatformAdmin()
            && $this->isRequired()
            && $user->two_factor_confirmed_at === null;
    }
}
