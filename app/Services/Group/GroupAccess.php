<?php

declare(strict_types=1);

namespace App\Services\Group;

use App\Data\Group\GroupScope;
use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class GroupAccess
{
    public function __construct(private readonly StaffProperties $staffProperties) {}

    public function forGroup(User $user, PropertyGroup $group): ?GroupScope
    {
        $properties = $group->properties()->whereKey($this->staffProperties->activePropertyIds($user))
            ->where('status', PropertyStatus::Live)->with('settings')->orderBy('id')->get();

        if ($properties->count() < 2 || $user->isDeactivated()) {
            return null;
        }

        return new GroupScope($group, array_values($properties->all()), $this->permissions($user, array_values(array_map(intval(...), $properties->modelKeys()))));
    }

    /** @return list<array{id: int, name: string, propertyCount: int}> */
    public function directory(User $user): array
    {
        $ids = $this->staffProperties->activePropertyIds($user);
        $visible = static fn (Builder $query) => $query->whereKey($ids)->where('status', PropertyStatus::Live);

        return array_values(PropertyGroup::query()->whereHas('properties', $visible, '>=', 2)
            ->withCount(['properties' => $visible])->orderBy('name')->orderBy('id')->get()
            ->map(static fn (PropertyGroup $group): array => [
                'id' => $group->id, 'name' => $group->name, 'propertyCount' => (int) $group->getAttribute('properties_count'),
            ])->all());
    }

    /**
     * Groups for the workspace switcher, from the properties already loaded: no query unless one qualifies.
     *
     * @param  Collection<int, Property>  $properties  the user's accessible properties
     * @return list<array{id: int, name: string}>
     */
    public function switcherFor(Collection $properties): array
    {
        $ids = $properties->where('status', PropertyStatus::Live)->whereNotNull('property_group_id')
            ->countBy('property_group_id')->filter(static fn (int $count): bool => $count >= 2)->keys()->all();

        return $ids === [] ? [] : array_values(PropertyGroup::query()->whereKey($ids)->orderBy('name')->orderBy('id')->get()
            ->map(static fn (PropertyGroup $group): array => ['id' => $group->id, 'name' => $group->name])->all());
    }

    /** @param list<int> $propertyIds
     * @return array<int, list<string>>
     */
    private function permissions(User $user, array $propertyIds): array
    {
        $rolePermissions = DB::table('model_has_roles as assigned')
            ->join('roles', static fn (JoinClause $join) => $join->on('roles.id', '=', 'assigned.role_id')
                ->on('roles.property_id', '=', 'assigned.property_id'))
            ->join('role_has_permissions as grant', 'grant.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'grant.permission_id')
            ->select('assigned.property_id', 'permissions.name');
        $directPermissions = DB::table('model_has_permissions as assigned')
            ->join('permissions', 'permissions.id', '=', 'assigned.permission_id')
            ->select('assigned.property_id', 'permissions.name');

        $scope = static fn ($query) => $query->where('assigned.model_id', $user->id)
            ->where('assigned.model_type', $user->getMorphClass())
            ->where('permissions.guard_name', 'web')
            ->whereIn('assigned.property_id', $propertyIds);

        $permissions = [];
        foreach ($scope($rolePermissions)->union($scope($directPermissions))->get() as $row) {
            $permissions[(int) $row->property_id][] = (string) $row->name;
        }

        return $permissions;
    }
}
