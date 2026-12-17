<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\PropertyGroup;
use App\Models\Staff\Role;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

test('admin property group routes enforce admin gate and 2FA on writes', function () {
    config()->set('platform.require_admin_2fa', true);
    $nonAdmin = User::factory()->create();
    $adminNo2fa = User::factory()->admin()->create();
    $group = PropertyGroup::factory()->create();
    $property = PropertyTestHelper::createProperty();

    $this->actingAs($nonAdmin)->get(route('admin.property-groups.index'))->assertNotFound();
    $this->actingAs($nonAdmin)->post(route('admin.property-groups.store'), ['name' => 'G'])->assertNotFound();

    $this->actingAs($adminNo2fa)
        ->postJson(route('admin.property-groups.store'), ['name' => 'Tanini'])
        ->assertForbidden();

    $this->actingAs($adminNo2fa)
        ->putJson(route('admin.property-groups.update', $group), ['name' => 'New'])
        ->assertForbidden();

    $this->actingAs($adminNo2fa)
        ->postJson(route('admin.property-groups.properties.store', [$group, $property]))
        ->assertForbidden();
});

test('being in a property group grants no access until explicitly granted with a role', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $outsideProperty = PropertyTestHelper::createProperty(live: true);

    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $ownerB = PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner);
    $outsideStaff = PropertyTestHelper::addStaff($outsideProperty, DefaultRoleEnum::FrontDesk);

    $this->actingAs($admin)
        ->post(route('admin.property-groups.store'), ['name' => 'Tanini Resorts'])
        ->assertRedirect(route('admin.property-groups.index'));

    $group = PropertyGroup::query()->where('name', 'Tanini Resorts')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.property-groups.update', $group), ['name' => 'Tanini Group'])
        ->assertRedirect(route('admin.property-groups.index'));

    $this->actingAs($admin)
        ->post(route('admin.property-groups.properties.store', [$group, $propertyA]))
        ->assertRedirect(route('admin.property-groups.index'));

    $this->actingAs($admin)
        ->post(route('admin.property-groups.properties.store', [$group, $propertyB]))
        ->assertRedirect(route('admin.property-groups.index'));

    // Being in the same group gives ownerA NO access to propertyB.
    $this->actingAs($ownerA)->get(route('property.dashboard', $propertyB))->assertNotFound();

    $frontDeskRoleB = Role::query()
        ->where('property_id', $propertyB->id)
        ->where('default_role', DefaultRoleEnum::FrontDesk)
        ->firstOrFail();

    // Staff outside the group cannot be granted access to propertyB.
    $this->actingAs($ownerB)
        ->postJson(route('property.settings.staff.access.store', $propertyB), [
            'user_id' => $outsideStaff->id,
            'role_id' => $frontDeskRoleB->id,
        ])
        ->assertStatus(422);

    // Owner of B grants ownerA FrontDesk access at B.
    $this->actingAs($ownerB)
        ->post(route('property.settings.staff.access.store', $propertyB), [
            'user_id' => $ownerA->id,
            'role_id' => $frontDeskRoleB->id,
        ])
        ->assertRedirect(route('property.settings.staff.index', $propertyB));

    // ownerA can now open B's dashboard, but has FrontDesk role at B (no settings.manage!).
    $this->actingAs($ownerA)->get(route('property.dashboard', $propertyB))->assertOk();
    $this->actingAs($ownerA)->get(route('property.settings.profile', $propertyB))->assertForbidden();

    // Removing propertyB from the group is refused while shared active staff cross it.
    $this->actingAs($admin)
        ->deleteJson(route('admin.property-groups.properties.destroy', [$group, $propertyB]))
        ->assertStatus(422);

    // After deactivating ownerA at B, removing propertyB from the group succeeds.
    $this->actingAs($ownerB)
        ->post(route('property.settings.staff.deactivate', [$propertyB, $ownerA]))
        ->assertRedirect(route('property.settings.staff.index', $propertyB));

    $this->actingAs($admin)
        ->delete(route('admin.property-groups.properties.destroy', [$group, $propertyB]))
        ->assertRedirect(route('admin.property-groups.index'));

    expect($propertyB->refresh()->property_group_id)->toBeNull();

    $this->actingAs($admin)
        ->get(route('admin.property-groups.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/property-groups/index')
            ->has('groups')
            ->has('availableProperties'),
        );
});

test('granting group access enforces 404, 403, and role escalation guards', function () {
    $group = PropertyGroup::factory()->create();
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $propertyA->forceFill(['property_group_id' => $group->id])->save();
    $propertyB->forceFill(['property_group_id' => $group->id])->save();

    $staffA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);
    $managerB = PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Manager);
    $frontDeskB = PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::FrontDesk);

    $ownerRoleB = Role::query()->where('property_id', $propertyB->id)->where('default_role', DefaultRoleEnum::Owner)->firstOrFail();
    $managerRoleB = Role::query()->where('property_id', $propertyB->id)->where('default_role', DefaultRoleEnum::Manager)->firstOrFail();

    // Another property -> 404.
    $this->actingAs($staffA)
        ->post(route('property.settings.staff.access.store', $propertyB), [
            'user_id' => $staffA->id,
            'role_id' => $ownerRoleB->id,
        ])
        ->assertNotFound();

    // No staff.manage permission -> 403.
    $this->actingAs($frontDeskB)
        ->post(route('property.settings.staff.access.store', $propertyB), [
            'user_id' => $staffA->id,
            'role_id' => $ownerRoleB->id,
        ])
        ->assertForbidden();

    // Manager cannot grant Owner role.
    $this->actingAs($managerB)
        ->postJson(route('property.settings.staff.access.store', $propertyB), [
            'user_id' => $staffA->id,
            'role_id' => $ownerRoleB->id,
        ])
        ->assertForbidden();

    // Custom role with staff.manage only cannot grant Manager (which has settings.manage).
    $recruiterRole = Role::query()->create(['property_id' => $propertyB->id, 'name' => 'Recruiter', 'guard_name' => 'web']);
    $recruiterRole->permissions()->attach(Permission::query()->where('name', PermissionEnum::StaffManage->value)->value('id'));
    $recruiterB = PropertyTestHelper::addStaff($propertyB, $recruiterRole);

    $this->actingAs($recruiterB)
        ->postJson(route('property.settings.staff.access.store', $propertyB), [
            'user_id' => $staffA->id,
            'role_id' => $managerRoleB->id,
        ])
        ->assertForbidden();
});

test('only an empty property group can be deleted', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $group = PropertyGroup::factory()->create();
    $property = PropertyTestHelper::createProperty();
    $property->forceFill(['property_group_id' => $group->id])->save();

    $this->actingAs($admin)->deleteJson(route('admin.property-groups.destroy', $group))->assertStatus(422);
    expect($group->fresh())->not->toBeNull();

    $property->forceFill(['property_group_id' => null])->save();
    $this->delete(route('admin.property-groups.destroy', $group))->assertRedirect(route('admin.property-groups.index'));
    expect($group->fresh())->toBeNull();

    $this->actingAs(User::factory()->create())
        ->delete(route('admin.property-groups.destroy', PropertyGroup::factory()->create()))->assertNotFound();
});
