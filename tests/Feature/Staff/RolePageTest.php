<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Staff\Role;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

test('roles page marks only roles the actor is allowed to edit as editable', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $ownerRole = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::Owner)
        ->firstOrFail();

    $frontDeskRole = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::FrontDesk)
        ->firstOrFail();

    $this->actingAs($owner)
        ->get(route('property.settings.roles.index', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('property/settings/roles')
            ->where('editableRoleIds', function ($ids) use ($ownerRole, $frontDeskRole): bool {
                $list = $ids instanceof Collection ? $ids->all() : (array) $ids;

                return ! in_array($ownerRole->id, $list, true)
                    && in_array($frontDeskRole->id, $list, true);
            }),
        );

    // Custom role with roles.manage cannot edit its own role or roles with higher permissions.
    $limitedRole = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'Role Auditor',
        'guard_name' => 'web',
    ]);
    $limitedRole->permissions()->attach(
        Permission::query()->where('name', PermissionEnum::RolesManage->value)->value('id'),
    );
    $limitedUser = PropertyTestHelper::addStaff($property, $limitedRole);

    $this->actingAs($limitedUser)
        ->get(route('property.settings.roles.index', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('property/settings/roles')
            ->where('editableRoleIds', function ($ids) use ($limitedRole, $ownerRole, $frontDeskRole): bool {
                $list = $ids instanceof Collection ? $ids->all() : (array) $ids;

                return ! in_array($limitedRole->id, $list, true)
                    && ! in_array($ownerRole->id, $list, true)
                    && ! in_array($frontDeskRole->id, $list, true);
            }),
        );
});
