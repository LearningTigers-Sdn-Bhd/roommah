<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final class UpdateRolePermissions
{
    public function __construct(
        private RoleGuard $roleGuard,
        private PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * @param  array<int, list<PermissionEnum>>  $permissionsByRoleId
     */
    public function __invoke(User $actor, Property $property, array $permissionsByRoleId): int
    {
        $changed = DB::transaction(function () use ($actor, $property, $permissionsByRoleId): int {
            $roleIds = array_keys($permissionsByRoleId);

            if ($roleIds === []) {
                return 0;
            }

            $roles = Role::query()
                ->where('property_id', $property->id)
                ->whereKey($roleIds)
                ->with('permissions')
                ->lockForUpdate()
                ->get();

            if ($roles->count() !== count($roleIds)) {
                throw ActionRefused::because(
                    __('One or more roles do not belong to this property.'),
                    'invalid_role_id',
                );
            }

            $permissionIds = Permission::query()
                ->where('guard_name', 'web')
                ->pluck('id', 'name');

            $changed = 0;

            foreach ($roles as $role) {
                $requested = $permissionsByRoleId[$role->id];
                $before = $role->permissions->pluck('name')->sort()->values()->all();
                $after = collect($requested)
                    ->map(static fn (PermissionEnum $permission): string => $permission->value)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                if ($before === $after) {
                    continue;
                }

                if ($role->isOwner()) {
                    throw ActionRefused::because(
                        __('The Owner role always has every permission and cannot be edited.'),
                        'owner_role_locked',
                        403,
                    );
                }

                if ($this->roleGuard->holdsRole($property, $actor, $role)) {
                    throw ActionRefused::because(
                        __('You cannot edit your own role.'),
                        'cannot_edit_own_role',
                        403,
                    );
                }

                if (! $this->roleGuard->canEditRole($property, $actor, $role, $requested)) {
                    throw ActionRefused::because(
                        __('You cannot edit a role or grant permissions that you do not hold yourself.'),
                        'permission_escalation_refused',
                        403,
                    );
                }

                $role->permissions()->sync($permissionIds->only($after)->values()->all());
                $changed++;

                activity()
                    ->performedOn($role)
                    ->causedBy($actor)
                    ->event('role.permissions-updated')
                    ->withProperties(['old' => $before, 'new' => $after])
                    ->tap(function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })
                    ->log('Role permissions updated');
            }

            return $changed;
        });

        if ($changed > 0) {
            $this->permissionRegistrar->forgetCachedPermissions();
        }

        return $changed;
    }
}
