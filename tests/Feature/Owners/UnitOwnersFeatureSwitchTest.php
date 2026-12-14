<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Features\UnitOwners;
use App\Models\Staff\Role;
use App\Models\User;
use Laravel\Pennant\Feature;
use Tests\Support\OwnersTestHelper;

test('a platform admin turns unit owners on and off for one property only', function () {
    ['property' => $property] = OwnersTestHelper::world(featureOn: false);
    $other = OwnersTestHelper::world(featureOn: false)['property'];
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)->post('/admin/properties/'.$property->code.'/unit-owners/feature', ['active' => true]);

    expect(Feature::for($property)->active(UnitOwners::class))->toBeTrue()
        ->and(Feature::for($other)->active(UnitOwners::class))->toBeFalse();
});

test('staff cannot switch the feature themselves', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world(featureOn: false);

    $this->actingAs($staff)->post('/admin/properties/'.$property->code.'/unit-owners/feature', ['active' => true])->assertNotFound();

    expect(Feature::for($property)->active(UnitOwners::class))->toBeFalse();
});

test('owner statement permissions go to the owner, manager and finance roles only', function () {
    ['property' => $property] = OwnersTestHelper::world();

    $granted = Role::query()->with('permissions')->where('property_id', $property->id)->whereNotNull('default_role')->get()
        ->filter(fn (Role $role) => $role->permissions->contains('name', PermissionEnum::OwnerStatementsManage->value))
        ->map(fn (Role $role) => $role->default_role)->values()->all();

    expect($granted)->toEqualCanonicalizing([DefaultRoleEnum::Owner, DefaultRoleEnum::Manager, DefaultRoleEnum::Finance]);
});
