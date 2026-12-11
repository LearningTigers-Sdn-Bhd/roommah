<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\Staff\PermissionEnum;
use App\Models\Staff\Role;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final class SyncPermissions
{
    public function __construct(
        private PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Create a permission row for every new PermissionEnum case and grant only
     * newly created permissions to matching default roles.
     *
     * @return int Number of newly created permissions.
     */
    public function __invoke(): int
    {
        $created = DB::transaction(function (): int {
            /** @var list<string> $existingNames */
            $existingNames = Permission::query()
                ->where('guard_name', 'web')
                ->pluck('name')
                ->all();

            /** @var array<string, int> $newPermissionIds */
            $newPermissionIds = [];

            foreach (PermissionEnum::cases() as $permission) {
                if (! in_array($permission->value, $existingNames, true)) {
                    $createdPermission = Permission::query()->create([
                        'name' => $permission->value,
                        'guard_name' => 'web',
                    ]);
                    $newPermissionIds[$permission->value] = (int) $createdPermission->id;
                }
            }

            if ($newPermissionIds === []) {
                return 0;
            }

            Role::query()
                ->whereNotNull('default_role')
                ->lazyById()
                ->each(function (Role $role) use ($newPermissionIds): void {
                    if ($role->default_role === null) {
                        return;
                    }

                    $defaultNames = array_map(
                        static fn (PermissionEnum $permission): string => $permission->value,
                        $role->default_role->permissions(),
                    );

                    $idsToAttach = array_values(array_intersect_key($newPermissionIds, array_flip($defaultNames)));

                    if ($idsToAttach !== []) {
                        $role->permissions()->syncWithoutDetaching($idsToAttach);
                    }
                });

            return count($newPermissionIds);
        });

        if ($created > 0) {
            // Before the commit, another request could cache the old roles again.
            DB::afterCommit(fn () => $this->permissionRegistrar->forgetCachedPermissions());
        }

        return $created;
    }
}
