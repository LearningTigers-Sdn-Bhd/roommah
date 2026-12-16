<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Property\PropertyStatus;
use App\Models\User;
use App\Services\Platform\PartnerAccess;
use App\Services\Staff\PropertyOwners;
use App\Services\Staff\StaffProperties;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, StaffProperties $properties, PropertyOwners $owners, PartnerAccess $partners): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isPlatformAdmin()) {
            return to_route('admin.dashboard');
        }

        if ($user->is_company_user) {
            return to_route('portal.dashboard');
        }

        if ($user->is_unit_owner) {
            return to_route('owner.index');
        }

        if ($partners->activeFor($user) !== null) {
            return to_route('partner.index');
        }

        $accessible = $properties->accessibleProperties($user);
        $property = $accessible->first();

        if ($accessible->count() === 1 && $property !== null && in_array($property->status, [PropertyStatus::Onboarding, PropertyStatus::PendingApproval], true) && $owners->isOwner($property, $user)) {
            return to_route('property.onboarding.show', $property);
        }

        return Inertia::render('dashboard');
    }
}
