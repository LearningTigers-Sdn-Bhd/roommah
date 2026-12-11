<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Horizon allows every user in local. Outside local the gate must pass.
     */
    protected function gate(): void
    {
        Gate::define(
            'viewHorizon',
            fn (?User $user = null): bool => $user instanceof User && $this->isPlatformAdmin($user),
        );
    }

    /**
     * Platform admin accounts arrive in phase 01. Until then the owner lists
     * their emails in HORIZON_ADMINS.
     */
    private function isPlatformAdmin(User $user): bool
    {
        $admins = config('horizon.admins', []);

        return $user->hasVerifiedEmail() && is_array($admins) && in_array(mb_strtolower($user->email), $admins, true);
    }
}
