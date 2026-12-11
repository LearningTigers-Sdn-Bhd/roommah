<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Enforces privilege-escalation boundaries on the server:
 * - Nobody may edit their own role.
 * - Nobody may assign a role or grant a permission they themselves lack.
 * - Only an Owner may assign the Owner role.
 */
final class RoleGuard
{
    public function isOwner(Property $property, User $user): bool
    {
        return $this->withTeam($property, $user, static function () use ($user): bool {
            return $user->roles->contains(
                static fn (Model $role): bool => $role instanceof Role && $role->default_role === DefaultRoleEnum::Owner,
            );
        });
    }

    /**
     * @return list<string>
     */
    public function actorPermissions(Property $property, User $user): array
    {
        return $this->withTeam($property, $user, static function () use ($user): array {
            /** @var list<string> $names */
            $names = $user->getAllPermissions()
                ->pluck('name')
                ->unique()
                ->sort()
                ->values()
                ->all();

            return $names;
        });
    }

    public function holdsRole(Property $property, User $user, Role $role): bool
    {
        return $this->withTeam($property, $user, static function () use ($user, $role): bool {
            return $user->roles->contains(static fn (Model $assigned): bool => $assigned instanceof Role && $assigned->id === $role->id);
        });
    }

    public function canAssignRole(Property $property, User $actor, Role $role): bool
    {
        if ($role->property_id !== $property->id) {
            return false;
        }

        if ($role->isOwner()) {
            return $this->isOwner($property, $actor);
        }

        $actorPermissions = $this->actorPermissions($property, $actor);
        $rolePermissions = $role->permissions()->pluck('name')->all();

        return array_diff($rolePermissions, $actorPermissions) === [];
    }

    /**
     * An actor may only manage staff who hold no permission the actor lacks.
     * Only an Owner may manage another Owner.
     */
    public function canManageStaff(Property $property, User $actor, User $staff): bool
    {
        if ($this->isOwner($property, $staff) && ! $this->isOwner($property, $actor)) {
            return false;
        }

        return array_diff(
            $this->actorPermissions($property, $staff),
            $this->actorPermissions($property, $actor),
        ) === [];
    }

    /**
     * @param  list<PermissionEnum>  $requestedPermissions
     */
    public function canEditRole(Property $property, User $actor, Role $role, array $requestedPermissions): bool
    {
        if ($role->property_id !== $property->id || $role->isOwner()) {
            return false;
        }

        if ($this->holdsRole($property, $actor, $role)) {
            return false;
        }

        $actorPermissions = $this->actorPermissions($property, $actor);
        $requestedNames = array_map(static fn (PermissionEnum $permission): string => $permission->value, $requestedPermissions);

        if (array_diff($requestedNames, $actorPermissions) !== []) {
            return false;
        }

        $existingNames = $role->permissions()->pluck('name')->all();

        return array_diff($existingNames, $actorPermissions) === [];
    }

    /**
     * @return Collection<int, Role>
     */
    public function assignableRoles(Property $property, User $actor): Collection
    {
        $isOwner = $this->isOwner($property, $actor);
        $actorPermissions = $this->actorPermissions($property, $actor);

        return Role::query()
            ->where('property_id', $property->id)
            ->with('permissions')
            ->orderByRaw('default_role IS NULL')
            ->orderBy('id')
            ->get()
            ->filter(static function (Role $role) use ($isOwner, $actorPermissions): bool {
                if ($role->isOwner()) {
                    return $isOwner;
                }

                $rolePermissions = $role->permissions->pluck('name')->all();

                return array_diff($rolePermissions, $actorPermissions) === [];
            })
            ->values();
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withTeam(Property $property, User $user, callable $callback): mixed
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($property->id);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $callback();
        } finally {
            setPermissionsTeamId($previousTeamId);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
