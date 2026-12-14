<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Enums\Property\PropertyStatus;
use App\Features\UnitOwners;
use App\Models\Owners\UnitOwnerUser;
use App\Models\Property\Property;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens `/owner/{property:code}` to an owner login that has an active link at that property. Everyone else gets 404,
 * so the pages cannot be found. The link is read on every request, so a revoked link, an archived owner, a property
 * that is not live or a switched-off feature closes the portal at once. The owner is never taken from the request.
 */
final class EnsureUnitOwnerAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException(redirectTo: route('login'));
        }

        // The owner controllers do not type-hint Property, so the route has not bound it: resolve it from its code here.
        $property = $request->route('property');
        $property = is_string($property) ? (new Property)->resolveRouteBinding($property) : $property;

        abort_unless($property instanceof Property && $user->is_unit_owner && ! $user->isDeactivated(), 404);
        $request->route()?->setParameter('property', $property);
        abort_unless($property->status === PropertyStatus::Live && Feature::for($property)->active(UnitOwners::class), 404);

        $link = UnitOwnerUser::query()
            ->where('user_id', $user->id)
            ->where('property_id', $property->id)
            ->where('status', UnitOwnerLinkStatus::Active->value)
            ->whereHas('unitOwner', fn ($owners) => $owners->whereNull('archived_at')->where('property_id', $property->id))
            ->with(['unitOwner', 'property.settings'])
            ->first();

        abort_unless($link instanceof UnitOwnerUser, 404);

        $request->attributes->set('unitOwnerLink', $link);
        URL::defaults(['property' => $property->code]);

        return $next($request);
    }
}
