<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;

final class GrantPropertyAccess
{
    public function __construct(
        private RoleGuard $roleGuard,
    ) {}

    /**
     * Grant an active staff member of another property in the same group access to
     * this property with a role here. Being in a group gives no access by itself.
     */
    public function __invoke(User $actor, Property $property, User $staff, Role $role): void
    {
        if (! $this->roleGuard->canAssignRole($property, $actor, $role)) {
            throw ActionRefused::because(
                __('You do not have permission to assign this role.'),
                'role_assignment_refused',
                403,
            );
        }

        DB::transaction(function () use ($actor, $property, $staff, $role): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($locked->property_group_id === null) {
                throw ActionRefused::because(
                    __('This property is not part of a property group.'),
                    'property_not_in_group',
                );
            }

            $alreadyMember = PropertyMembership::query()
                ->where('property_id', $locked->id)
                ->where('user_id', $staff->id)
                ->exists();

            if ($alreadyMember) {
                throw ActionRefused::because(
                    __('This staff member already has a membership at this property.'),
                    'already_property_member',
                );
            }

            $hasActiveMembershipInSameGroup = PropertyMembership::query()
                ->where('property_memberships.user_id', $staff->id)
                ->whereNull('property_memberships.deactivated_at')
                ->where('property_memberships.property_id', '<>', $locked->id)
                ->join('properties', 'properties.id', '=', 'property_memberships.property_id')
                ->where('properties.property_group_id', $locked->property_group_id)
                ->exists();

            if (! $hasActiveMembershipInSameGroup) {
                throw ActionRefused::because(
                    __('Staff can only be granted access from another property in the same group.'),
                    'staff_not_in_group',
                );
            }

            $staff->memberships()->create(['property_id' => $locked->id]);

            $previousTeamId = getPermissionsTeamId();
            setPermissionsTeamId($locked->id);

            try {
                $staff->unsetRelation('roles')->unsetRelation('permissions');
                $staff->assignRole($role);
            } finally {
                setPermissionsTeamId($previousTeamId);
                $staff->unsetRelation('roles')->unsetRelation('permissions');
            }

            activity()
                ->performedOn($staff)
                ->causedBy($actor)
                ->event('staff.access-granted')
                ->withProperties(['role' => $role->name])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Staff granted access from property group');
        });
    }
}
