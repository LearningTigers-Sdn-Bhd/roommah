<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Staff\PropertyOwners;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;

final class AssignStaffRole
{
    public function __construct(
        private PropertyOwners $owners,
        private RoleGuard $roleGuard,
    ) {}

    public function __invoke(User $actor, Property $property, User $staff, Role $role): void
    {
        if ($actor->is($staff)) {
            throw ActionRefused::because(
                __('You cannot change your own role.'),
                'cannot_change_own_role',
                403,
            );
        }

        DB::transaction(function () use ($actor, $property, $staff, $role): void {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            if (! $this->roleGuard->canAssignRole($property, $actor, $role)) {
                throw ActionRefused::because(
                    __('You do not have permission to assign this role.'),
                    'role_assignment_refused',
                    403,
                );
            }

            $hasMembership = PropertyMembership::query()
                ->where('property_id', $property->id)
                ->where('user_id', $staff->id)
                ->exists();

            if (! $hasMembership) {
                throw ActionRefused::because(
                    __('That user is not a member of this property.'),
                    'staff_not_found',
                    404,
                );
            }

            $staffIsOwner = $this->owners->isOwner($property, $staff);

            if ($staffIsOwner && ! $this->owners->isOwner($property, $actor)) {
                throw ActionRefused::because(
                    __('Only an Owner can change another Owner\'s role.'),
                    'owner_required',
                    403,
                );
            }

            if (! $this->roleGuard->canManageStaff($property, $actor, $staff)) {
                throw ActionRefused::because(
                    __('You cannot change the role of staff who hold permissions that you do not hold yourself.'),
                    'staff_outranks_actor',
                    403,
                );
            }

            if ($staffIsOwner && ! $role->isOwner() && ! $this->owners->hasActiveOwnerOtherThan($property, $staff)) {
                throw ActionRefused::because(
                    __('A property must keep at least one active Owner. Assign another Owner first.'),
                    'last_owner_protected',
                );
            }

            $previousTeamId = getPermissionsTeamId();
            setPermissionsTeamId($property->id);

            try {
                $staff->unsetRelation('roles')->unsetRelation('permissions');
                $before = $staff->roles()->value('name');
                $staff->syncRoles($role);
            } finally {
                setPermissionsTeamId($previousTeamId);
                $staff->unsetRelation('roles')->unsetRelation('permissions');
            }

            activity()
                ->performedOn($staff)
                ->causedBy($actor)
                ->event('staff.role-assigned')
                ->withProperties(['old' => $before, 'new' => $role->name])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Staff role assigned');
        });
    }
}
