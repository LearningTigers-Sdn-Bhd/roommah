<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
    }

    private function configureGates(): void
    {
        Gate::define('admin', fn (User $user): Response => $user->isPlatformAdmin()
            ? Response::allow()
            : Response::denyAsNotFound(),
        );
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Lazy loading, silently discarded attributes and missing attributes are
        // bugs here, but production must still serve the request.
        Model::shouldBeStrict(! app()->isProduction());

        // Class names never reach the database. Modules add their alias with
        // their first polymorphic relation.
        Relation::enforceMorphMap([]);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
