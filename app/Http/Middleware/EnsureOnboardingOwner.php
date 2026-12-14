<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Staff\PropertyOwners;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureOnboardingOwner
{
    public function __construct(private readonly PropertyOwners $owners) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');
        $user = $request->user();
        abort_unless($property instanceof Property && $user instanceof User, 404);

        if ($property->status === PropertyStatus::Live && $request->isMethodSafe() && ! $request->expectsJson()) {
            return to_route('property.dashboard', $property);
        }

        if (in_array($property->status, [PropertyStatus::Onboarding, PropertyStatus::PendingApproval], true) && $this->owners->isOwner($property, $user)) {
            return $next($request);
        }

        if ($request->isMethodSafe() && ! $request->expectsJson()) {
            return to_route('property.not-live', $property);
        }

        abort(403, __('Only the property owner can change setup while the property is onboarding.'));
    }
}
