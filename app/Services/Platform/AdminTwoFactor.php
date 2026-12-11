<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\User;
use Illuminate\Contracts\Foundation\Application;

final class AdminTwoFactor
{
    public function __construct(
        private readonly Application $app,
    ) {}

    public function isRequired(): bool
    {
        if ($this->app->isLocal()) {
            return (bool) config('platform.require_admin_two_factor', true);
        }

        // Outside local, platform admin two-factor is always required (SEC-09).
        return true;
    }

    public function isMissingFor(?User $user): bool
    {
        return $user instanceof User
            && $user->isPlatformAdmin()
            && $this->isRequired()
            && $user->two_factor_confirmed_at === null;
    }
}
