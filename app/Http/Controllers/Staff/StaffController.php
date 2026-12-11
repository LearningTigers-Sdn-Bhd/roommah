<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\AssignStaffRole;
use App\Actions\Staff\DeactivateStaff;
use App\Actions\Staff\ReactivateStaff;
use App\Data\Staff\RoleData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\AssignStaffRoleRequest;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Staff\PropertyStaff;
use App\Services\Staff\RoleGuard;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class StaffController extends Controller
{
    public function index(
        Request $request,
        Property $property,
        PropertyStaff $propertyStaff,
        RoleGuard $roleGuard,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('property/settings/staff', [
            'tab' => 'active',
            'staff' => $propertyStaff->listMembers($property, deactivated: false),
            'assignableRoles' => $roleGuard->assignableRoles($property, $actor)
                ->map(static fn (Role $role): RoleData => RoleData::fromRole($role))
                ->values()
                ->all(),
        ]);
    }

    public function deactivated(Property $property, PropertyStaff $propertyStaff): Response
    {
        return Inertia::render('property/settings/staff', [
            'tab' => 'deactivated',
            'staff' => $propertyStaff->listMembers($property, deactivated: true),
            'assignableRoles' => [],
        ]);
    }

    public function invited(
        Request $request,
        Property $property,
        PropertyStaff $propertyStaff,
        RoleGuard $roleGuard,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('property/settings/staff', [
            'tab' => 'invited',
            'invitations' => $propertyStaff->listOpenInvitations($property),
            'assignableRoles' => $roleGuard->assignableRoles($property, $actor)
                ->map(static fn (Role $role): RoleData => RoleData::fromRole($role))
                ->values()
                ->all(),
        ]);
    }

    public function assignRole(
        AssignStaffRoleRequest $request,
        Property $property,
        User $user,
        AssignStaffRole $assignStaffRole,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $role = Role::query()
            ->where('property_id', $property->id)
            ->findOrFail((int) $validated['role_id']);

        $assignStaffRole($actor, $property, $user, $role);

        Toast::success(__('Role updated for :name.', ['name' => $user->name]));

        return to_route('property.settings.staff.index', ['property' => $property->code]);
    }

    public function deactivate(
        Request $request,
        Property $property,
        User $user,
        DeactivateStaff $deactivateStaff,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $deactivateStaff($actor, $property, $user);

        Toast::success(__(':name has been deactivated at this property.', ['name' => $user->name]));

        return to_route('property.settings.staff.index', ['property' => $property->code]);
    }

    public function reactivate(
        Request $request,
        Property $property,
        User $user,
        ReactivateStaff $reactivateStaff,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $reactivateStaff($actor, $property, $user);

        Toast::success(__(':name has been reactivated at this property.', ['name' => $user->name]));

        return to_route('property.settings.staff.deactivated', ['property' => $property->code]);
    }
}
