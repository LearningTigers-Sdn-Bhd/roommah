<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use App\Services\Group\GroupAccess;
use App\Services\Platform\PartnerAccess;
use App\Services\Staff\PropertyOwners;
use App\Services\Staff\StaffProperties;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, StaffProperties $properties, PropertyOwners $owners, PartnerAccess $partners, GroupAccess $groups): Response|RedirectResponse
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

        $group = $user->last_property_group_id === null ? null : PropertyGroup::query()->find($user->last_property_group_id);

        if ($group !== null && $groups->forGroup($user, $group) !== null) {
            return to_route('group.dashboard', $group);
        }

        $property = $properties->defaultFor($user);

        // Only a user with no property stays here.
        if ($property === null) {
            return Inertia::render('dashboard');
        }

        if (in_array($property->status, [PropertyStatus::Onboarding, PropertyStatus::PendingApproval], true) && $owners->isOwner($property, $user)) {
            return to_route('property.onboarding.show', $property);
        }

        return to_route('property.dashboard', $property);
    }
}
