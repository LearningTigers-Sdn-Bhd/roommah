<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class NotificationRecipients
{
    /**
     * Active staff members of the property whose role there holds the given permission,
     * and whose account is active. Uses a single query.
     *
     * @return Collection<int, User>
     */
    public function forPermission(Property $property, PermissionEnum $permission, ?User $except = null): Collection
    {
        $morphType = (new User)->getMorphClass();

        return User::query()
            ->whereNull('users.deactivated_at')
            ->when($except !== null, static fn ($query) => $query->where('users.id', '<>', $except->id))
            ->whereExists(static function (QueryBuilder $query) use ($property): void {
                $query->selectRaw('1')
                    ->from('property_memberships')
                    ->whereColumn('property_memberships.user_id', 'users.id')
                    ->where('property_memberships.property_id', $property->id)
                    ->whereNull('property_memberships.deactivated_at');
            })
            ->whereExists(static function (QueryBuilder $query) use ($property, $permission, $morphType): void {
                $query->selectRaw('1')
                    ->from('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
                    ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                    ->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.model_type', $morphType)
                    ->where('model_has_roles.property_id', $property->id)
                    ->where('roles.property_id', $property->id)
                    ->where('permissions.name', $permission->value);
            })
            ->orderBy('users.id')
            ->get();
    }

    /**
     * Active Owners of the property whose account is active. Uses a single query.
     *
     * @return Collection<int, User>
     */
    public function owners(Property $property): Collection
    {
        $morphType = (new User)->getMorphClass();

        return User::query()
            ->whereNull('users.deactivated_at')
            ->whereExists(static function (QueryBuilder $query) use ($property): void {
                $query->selectRaw('1')
                    ->from('property_memberships')
                    ->whereColumn('property_memberships.user_id', 'users.id')
                    ->where('property_memberships.property_id', $property->id)
                    ->whereNull('property_memberships.deactivated_at');
            })
            ->whereExists(static function (QueryBuilder $query) use ($property, $morphType): void {
                $query->selectRaw('1')
                    ->from('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.model_type', $morphType)
                    ->where('model_has_roles.property_id', $property->id)
                    ->where('roles.property_id', $property->id)
                    ->where('roles.default_role', DefaultRoleEnum::Owner->value);
            })
            ->orderBy('users.id')
            ->get();
    }

    /**
     * Re-verify eligibility at delivery time (e.g. inside a queued job with no permission team):
     * active account, active membership at the property, and still holds the role/permission.
     */
    public function canReceive(User $user, Property $property, NotificationType $type): bool
    {
        $isActiveMember = User::query()
            ->whereKey($user->id)
            ->whereNull('deactivated_at')
            ->whereExists(static function (QueryBuilder $query) use ($property): void {
                $query->selectRaw('1')
                    ->from((new PropertyMembership)->getTable())
                    ->whereColumn('property_memberships.user_id', 'users.id')
                    ->where('property_memberships.property_id', $property->id)
                    ->whereNull('property_memberships.deactivated_at');
            })
            ->exists();

        if (! $isActiveMember) {
            return false;
        }

        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($property->id);

        try {
            $user->unsetRelation('roles')->unsetRelation('permissions');

            if ($type->ownersOnly()) {
                return $user->roles()
                    ->where('roles.property_id', $property->id)
                    ->where('roles.default_role', DefaultRoleEnum::Owner->value)
                    ->exists();
            }

            $permission = $type->recipientPermission();

            if ($permission === null) {
                return true;
            }

            return $user->hasPermissionTo($permission->value);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
