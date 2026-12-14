<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Onboarding\RecordSetupActivity;
use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Staff\PropertyOwners;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class TrackOnboardingSettings
{
    public function __construct(
        private readonly RecordSetupActivity $recordActivity,
        private readonly PropertyOwners $owners,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe() || ! $this->isSetupRoute($request)
            || (! $response->isSuccessful() && ! $response->isRedirection())
            || ($response instanceof RedirectResponse && $response->exception !== null)) {
            return $response;
        }

        $property = $request->route('property');
        $user = $request->user();

        if ($property instanceof Property && $property->status === PropertyStatus::Onboarding
            && $user instanceof User && $user->hasVerifiedEmail() && $this->owners->isOwner($property, $user)) {
            ($this->recordActivity)($property);
        }

        return $response;
    }

    private function isSetupRoute(Request $request): bool
    {
        return $request->routeIs(
            'property.settings.profile.update', 'property.settings.general.update',
            'property.settings.registration-card.*', 'property.settings.staff.invitations.*',
            'rooms.room-types.*', 'rooms.rooms.*', 'rooms.room-groups.*',
            'catalogues.taxes.*', 'catalogues.room-revenue.*', 'catalogues.payment-methods.*',
            'finance.city-ledger.companies.store', 'finance.city-ledger.companies.update', 'finance.city-ledger.companies.bulk.store',
            'catalogues.charge-items.*', 'catalogues.discounts.*', 'settings.rate-plans.*', 'rates.calendar.*',
        ) && ! $request->routeIs('*.preview');
    }
}
