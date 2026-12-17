<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Staff\RememberWorkspace;
use App\Enums\Property\PropertyStatus;
use App\Models\Platform\SupportAccessSession;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Onboarding\SupportAccess;
use App\Services\Staff\PropertyOwners;
use App\Services\Staff\StaffProperties;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces property membership for `/p/{property:code}` routes, sets the
 * Spatie permission team, clears cached role/permission relations, and handles
 * suspended property redirects (403 for JSON).
 */
final class EnsurePropertyAccess
{
    public const string ACTIVE_PROPERTY_IDS = 'staffPropertyIds';

    public const string ONBOARDING_OWNER = 'onboardingOwner';

    public function __construct(
        private readonly StaffProperties $staffProperties,
        private readonly PropertyOwners $owners,
        private readonly RunSupportView $runSupportView,
        private readonly RememberWorkspace $rememberWorkspace,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException(redirectTo: route('login'));
        }

        $property = $request->route('property');

        abort_unless($property instanceof Property, 404);

        $support = $request->attributes->get(SupportAccess::ATTRIBUTE);
        if ($support instanceof SupportAccessSession) {
            return ($this->runSupportView)($request, $next, $property, $user, $support);
        }

        $propertyIds = $this->staffProperties->activePropertyIds($user);
        $request->attributes->set(self::ACTIVE_PROPERTY_IDS, $propertyIds);

        abort_unless(in_array($property->id, $propertyIds, true), 404);

        ($this->rememberWorkspace)($request, $user, ['last_property_id' => $property->id, 'last_property_group_id' => null]);

        setPermissionsTeamId($property->id);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        URL::defaults(['property' => $property->code]);

        if ($property->status === PropertyStatus::Suspended) {
            if ($request->expectsJson()) {
                abort(403, __('This property is suspended.'));
            }

            if (! $request->routeIs('property.suspended')) {
                return to_route('property.suspended', ['property' => $property->code]);
            }

            return $next($request);
        }

        if ($property->status === PropertyStatus::PendingApproval && ! $request->isMethodSafe()
            && ! $request->routeIs('property.onboarding.go-live.withdraw')) {
            abort(403, __('Withdraw the go-live request before changing setup.'));
        }

        if (in_array($property->status, [PropertyStatus::Onboarding, PropertyStatus::PendingApproval], true) && $request->routeIs('property.not-live')) {
            $request->attributes->set(self::ONBOARDING_OWNER, $this->owners->isOwner($property, $user));
        }

        if ($request->routeIs('property.suspended')) {
            return $property->status === PropertyStatus::Live
                ? to_route('property.dashboard', ['property' => $property->code])
                : to_route('property.not-live', ['property' => $property->code]);
        }

        return $next($request);
    }
}
