<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class NotificationRecipients
{
    /**
     * Active staff members of the property whose role there holds the given permission,
     * and whose account is active. Uses a single query.
     *
     * @return EloquentCollection<int, User>
     */
    public function forPermission(Property $property, PermissionEnum $permission, ?User $except = null): EloquentCollection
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
     * @return EloquentCollection<int, User>
     */
    public function owners(Property $property): EloquentCollection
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
     * Checked again at delivery time: active account, active membership at the property,
     * and still holds the role or permission.
     */
    public function canReceive(User $user, Property $property, NotificationType $type): bool
    {
        return in_array($type, $this->receivableTypes($user, $property)[$property->id] ?? [], true);
    }

    /**
     * What the user may receive at each property, keyed by property id. Uses a single query.
     *
     * @return array<int, list<NotificationType>>
     */
    public function receivableTypes(User $user, ?Property $property = null): array
    {
        $morphType = $user->getMorphClass();

        return DB::table('property_memberships')
            ->join('users', 'users.id', '=', 'property_memberships.user_id')
            ->leftJoin('model_has_roles', static function (JoinClause $join) use ($morphType): void {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->on('model_has_roles.property_id', '=', 'property_memberships.property_id')
                    ->where('model_has_roles.model_type', $morphType);
            })
            ->leftJoin('roles', static function (JoinClause $join): void {
                $join->on('roles.id', '=', 'model_has_roles.role_id')
                    ->on('roles.property_id', '=', 'property_memberships.property_id');
            })
            ->leftJoin('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->leftJoin('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('property_memberships.user_id', $user->id)
            ->whereNull('property_memberships.deactivated_at')
            ->whereNull('users.deactivated_at')
            ->when($property !== null, static fn (QueryBuilder $query) => $query->where('property_memberships.property_id', $property?->id))
            ->get(['property_memberships.property_id', 'roles.default_role', 'permissions.name as permission'])
            ->groupBy('property_id')
            ->map(static fn (Collection $rows): array => array_values(array_filter(
                NotificationType::cases(),
                static function (NotificationType $type) use ($rows): bool {
                    if ($type->ownersOnly()) {
                        return $rows->contains('default_role', DefaultRoleEnum::Owner->value);
                    }

                    $permission = $type->recipientPermission();

                    return $permission === null || $rows->contains('permission', $permission->value);
                },
            )))
            ->all();
    }
}
