<?php

declare(strict_types=1);

use App\Data\Staff\PropertyPermissionsData;
use App\Data\Staff\RoleData;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Staff\Role;
use App\Services\Staff\RoleGuard;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

test('retired grants stay out of role and session props without deleting history', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Manager)->sole();
    $old = Permission::query()->create(['name' => 'channel.manage', 'guard_name' => 'web']);
    $role->permissions()->attach($old->id);
    $names = $role->load('permissions')->permissions->pluck('name')->all();
    expect(RoleData::fromRole($role)->permissions)->not->toContain($old->name)
        ->and((new PropertyPermissionsData($names))->permissions)->not->toContain($old->name)
        ->and($names)->toContain($old->name);
});

test('permissions:sync is idempotent and never restores a permission an owner removed', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $manager = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::Manager)
        ->firstOrFail();

    // Owner removes settings.manage from Manager.
    $settingsPermission = Permission::query()->where('name', PermissionEnum::SettingsManage->value)->firstOrFail();
    $manager->permissions()->detach($settingsPermission->id);

    $this->artisan('permissions:sync')->assertSuccessful();

    // Removed permission stays removed!
    expect($manager->refresh()->permissions->pluck('name')->all())
        ->not->toContain(PermissionEnum::SettingsManage->value);

    // Deleting a permission row simulates a newly added permission case on next sync.
    $rolesManage = Permission::query()->where('name', PermissionEnum::RolesManage->value)->firstOrFail();
    $rolesManage->delete();

    $this->artisan('permissions:sync')->assertSuccessful();

    $ownerRole = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::Owner)
        ->firstOrFail();

    expect($ownerRole->permissions->pluck('name')->all())
        ->toContain(PermissionEnum::RolesManage->value);
});

test('roles routes enforce property isolation and roles.manage permission', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $managerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Manager);

    $this->actingAs($ownerA)->get(route('property.settings.roles.index', $propertyB))->assertNotFound();
    $this->actingAs($ownerA)->post(route('property.settings.roles.store', $propertyB), ['name' => 'Audit'])->assertNotFound();
    $this->actingAs($ownerA)->put(route('property.settings.roles.update', $propertyB), ['roles' => []])->assertNotFound();

    $this->actingAs($managerA)->get(route('property.settings.roles.index', $propertyA))->assertForbidden();
    $this->actingAs($managerA)->post(route('property.settings.roles.store', $propertyA), ['name' => 'Audit'])->assertForbidden();
    $this->actingAs($managerA)->put(route('property.settings.roles.update', $propertyA), ['roles' => []])->assertForbidden();
});

test('owner can create custom role and update non-owner role permissions', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $this->actingAs($owner)
        ->post(route('property.settings.roles.store', $property), ['name' => 'Supervisor'])
        ->assertRedirect(route('property.settings.roles.index', $property));

    $supervisor = Role::query()
        ->where('property_id', $property->id)
        ->where('name', 'Supervisor')
        ->firstOrFail();

    $this->actingAs($owner)
        ->put(route('property.settings.roles.update', $property), [
            'roles' => [
                $supervisor->id => [PermissionEnum::StaffView->value],
            ],
        ])
        ->assertRedirect(route('property.settings.roles.index', $property));

    expect($supervisor->refresh()->permissions->pluck('name')->all())
        ->toBe([PermissionEnum::StaffView->value]);
});

test('nobody can edit the Owner role, edit their own role, or grant a permission they lack', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $ownerRole = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::Owner)
        ->firstOrFail();

    // 1. Even Owner cannot edit the Owner role.
    $this->actingAs($owner)
        ->putJson(route('property.settings.roles.update', $property), [
            'roles' => [$ownerRole->id => []],
        ])
        ->assertForbidden();

    // 2. Create a custom role with ONLY roles.manage (lacks settings.manage).
    $roleEditor = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'Role Editor',
        'guard_name' => 'web',
    ]);
    $roleEditor->permissions()->attach(
        Permission::query()
            ->whereIn('name', [
                PermissionEnum::RolesManage->value,
                ...array_map(static fn (PermissionEnum $p): string => $p->value, DefaultRoleEnum::FrontDesk->permissions()),
            ])
            ->pluck('id'),
    );

    $editorUser = PropertyTestHelper::addStaff($property, $roleEditor);
    $frontDeskRole = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::FrontDesk)
        ->firstOrFail();

    // 2a. Cannot edit their own role.
    $this->actingAs($editorUser)
        ->putJson(route('property.settings.roles.update', $property), [
            'roles' => [$roleEditor->id => []],
        ])
        ->assertForbidden();

    // 2b. Cannot grant a permission they lack (settings.manage) to another role.
    $this->actingAs($editorUser)
        ->putJson(route('property.settings.roles.update', $property), [
            'roles' => [$frontDeskRole->id => [PermissionEnum::SettingsManage->value]],
        ])
        ->assertForbidden();

    // 2c. RoleGuard refuses assigning Owner or any role with permissions actor lacks.
    $guard = app(RoleGuard::class);
    $managerRole = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::Manager)
        ->firstOrFail();

    expect($guard->canAssignRole($property, $editorUser, $ownerRole))->toBeFalse()
        ->and($guard->canAssignRole($property, $editorUser, $managerRole))->toBeFalse()
        ->and($guard->canAssignRole($property, $editorUser, $frontDeskRole))->toBeTrue()
        ->and($guard->canAssignRole($property, $owner, $ownerRole))->toBeTrue();
});
