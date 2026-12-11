<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final class SeedDefaultRoles
{
    public function __construct(
        private SyncPermissions $syncPermissions,
        private PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Idempotently create the 5 default roles for a property with default permissions.
     */
    public function __invoke(Property $property): void
    {
        ($this->syncPermissions)();

        DB::transaction(function () use ($property): void {
            foreach (DefaultRoleEnum::cases() as $defaultRole) {
                $role = Role::query()->firstOrCreate(
                    [
                        'property_id' => $property->id,
                        'default_role' => $defaultRole,
                    ],
                    [
                        'name' => $defaultRole->label(),
                        'guard_name' => 'web',
                    ],
                );

                if (! $role->wasRecentlyCreated) {
                    continue;
                }

                $permissionNames = array_map(
                    static fn (PermissionEnum $permission): string => $permission->value,
                    $defaultRole->permissions(),
                );

                if ($permissionNames !== []) {
                    $ids = Permission::query()
                        ->where('guard_name', 'web')
                        ->whereIn('name', $permissionNames)
                        ->pluck('id')
                        ->all();

                    $role->permissions()->attach($ids);
                }
            }
        });

        // Before the commit, another request could cache the old roles again.
        DB::afterCommit(fn () => $this->permissionRegistrar->forgetCachedPermissions());
    }
}
