<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\EnsurePropertyAccess;
use App\Models\Property\Property;
use App\Models\User;
use App\Policies\CityLedger\ArInvoicePolicy;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AuthorizationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('void-document', [ArInvoicePolicy::class, 'mayVoid']);

        Gate::define('access-property', fn (User $user, Property $property): bool => in_array(
            $property->id, request()->attributes->get(EnsurePropertyAccess::ACTIVE_PROPERTY_IDS, []), true,
        ));

        Gate::define('admin', fn (User $user): Response => $user->isPlatformAdmin()
            ? Response::allow()
            : Response::denyAsNotFound(),
        );
    }
}
