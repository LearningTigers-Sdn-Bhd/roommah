<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Services\Platform\AdminTwoFactor;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Horizon allows every user in local. Outside local only active platform
     * admins with two-factor pass, because Horizon can retry and delete jobs.
     */
    protected function gate(): void
    {
        Gate::define(
            'viewHorizon',
            fn (?User $user = null): bool => $user instanceof User
                && $user->isPlatformAdmin()
                && ! $this->app->make(AdminTwoFactor::class)->isMissingFor($user),
        );
    }
}
