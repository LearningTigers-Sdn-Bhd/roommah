<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\CreateRole;
use App\Actions\Staff\UpdateRolePermissions;
use App\Data\Staff\PermissionData;
use App\Data\Staff\RoleData;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreRoleRequest;
use App\Http\Requests\Staff\UpdateRolePermissionsRequest;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Staff\RoleGuard;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RoleController extends Controller
{
    public function index(Request $request, Property $property, RoleGuard $roleGuard): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $actorPermissions = $roleGuard->actorPermissions($property, $actor);

        $roleModels = Role::query()
            ->where('property_id', $property->id)
            ->with('permissions')
            ->orderByRaw('default_role IS NULL')
            ->orderBy('id')
            ->get();

        $roles = $roleModels
            ->map(static fn (Role $role): RoleData => RoleData::fromRole($role))
            ->values()
            ->all();

        $editableRoleIds = $roleModels
            ->filter(static function (Role $role) use ($property, $actor, $actorPermissions, $roleGuard): bool {
                if ($role->isOwner() || $roleGuard->holdsRole($property, $actor, $role)) {
                    return false;
                }

                return array_diff($role->permissions->pluck('name')->all(), $actorPermissions) === [];
            })
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $permissions = array_map(
            static fn (PermissionEnum $permission): PermissionData => PermissionData::fromEnum($permission),
            PermissionEnum::cases(),
        );

        return Inertia::render('property/settings/roles', [
            'roles' => $roles,
            'permissions' => $permissions,
            'editableRoleIds' => $editableRoleIds,
        ]);
    }

    public function store(
        StoreRoleRequest $request,
        Property $property,
        CreateRole $createRole,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $role = $createRole($property, $actor, (string) $validated['name']);

        Toast::success(__('Role ":name" created.', ['name' => $role->name]));

        return to_route('property.settings.roles.index', ['property' => $property->code]);
    }

    public function update(
        UpdateRolePermissionsRequest $request,
        Property $property,
        UpdateRolePermissions $updateRolePermissions,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{roles: array<int|string, list<string>>} $validated */
        $validated = $request->validated();

        /** @var array<int, list<PermissionEnum>> $mapped */
        $mapped = [];

        foreach ($validated['roles'] as $roleId => $permissionNames) {
            $mapped[(int) $roleId] = array_map(
                static fn (string $name): PermissionEnum => PermissionEnum::from($name),
                $permissionNames,
            );
        }

        $updateRolePermissions($actor, $property, $mapped);

        Toast::success(__('Role permissions saved.'));

        return to_route('property.settings.roles.index', ['property' => $property->code]);
    }
}
