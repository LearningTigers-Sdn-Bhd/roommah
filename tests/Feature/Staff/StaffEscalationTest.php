<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\Property\PropertyGroup;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

function staffRole(Property $property, DefaultRoleEnum $role): Role
{
    return Role::query()->where('property_id', $property->id)->where('default_role', $role)->firstOrFail();
}

function recruiterAt(Property $property): User
{
    $role = Role::query()->create(['property_id' => $property->id, 'name' => 'Recruiter', 'guard_name' => 'web']);
    $role->permissions()->attach(Permission::query()
        ->whereIn('name', [PermissionEnum::StaffView->value, PermissionEnum::StaffManage->value])
        ->pluck('id'));

    return PropertyTestHelper::addStaff($property, $role);
}

function membershipOf(Property $property, User $user): PropertyMembership
{
    return PropertyMembership::query()->where('property_id', $property->id)->where('user_id', $user->id)->firstOrFail();
}

test('staff cannot demote, deactivate or reactivate someone with permissions they lack', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $recruiter = recruiterAt($property);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);

    $this->actingAs($recruiter)
        ->putJson(route('property.settings.staff.role.update', [$property, $manager]), [
            'role_id' => staffRole($property, DefaultRoleEnum::FrontDesk)->id,
        ])
        ->assertForbidden();
    $this->actingAs($recruiter)
        ->postJson(route('property.settings.staff.deactivate', [$property, $manager]))
        ->assertForbidden();

    membershipOf($property, $manager)->forceFill(['deactivated_at' => now()])->save();
    $this->actingAs($recruiter)
        ->postJson(route('property.settings.staff.reactivate', [$property, $manager]))
        ->assertForbidden();

    expect(membershipOf($property, $manager)->isActive())->toBeFalse();

    // They still manage staff below them.
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $this->actingAs($recruiter)
        ->post(route('property.settings.staff.deactivate', [$property, $frontDesk]))
        ->assertRedirect();
    $this->actingAs($recruiter)
        ->post(route('property.settings.staff.reactivate', [$property, $frontDesk]))
        ->assertRedirect();
    expect(membershipOf($property, $frontDesk)->isActive())->toBeTrue();
});

test('an owner role holds no extra permission yet only an owner manages owners and their invitations', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    PropertyTestHelper::addStaff($property);
    $everything = Role::query()->create(['property_id' => $property->id, 'name' => 'Deputy', 'guard_name' => 'web']);
    $everything->permissions()->attach(Permission::query()->pluck('id'));
    $deputy = PropertyTestHelper::addStaff($property, $everything);
    $gone = PropertyTestHelper::addStaff($property);
    membershipOf($property, $gone)->forceFill(['deactivated_at' => now()])->save();
    $invitation = StaffInvitation::factory()->create([
        'property_id' => $property->id,
        'role_id' => staffRole($property, DefaultRoleEnum::Owner)->id,
    ]);

    $this->actingAs($deputy)->postJson(route('property.settings.staff.reactivate', [$property, $gone]))->assertForbidden();
    $this->actingAs($deputy)->postJson(route('property.settings.staff.invitations.resend', [$property, $invitation]))->assertForbidden();
    $this->actingAs($deputy)->deleteJson(route('property.settings.staff.invitations.destroy', [$property, $invitation]))->assertForbidden();

    expect($invitation->refresh()->isOpen())->toBeTrue();
});

test('staff cannot give a role above their own or give a role to an outsider', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $outsider = User::factory()->create();

    $this->actingAs(recruiterAt($property))
        ->putJson(route('property.settings.staff.role.update', [$property, $frontDesk]), [
            'role_id' => staffRole($property, DefaultRoleEnum::Manager)->id,
        ])
        ->assertForbidden();

    $this->actingAs($owner)
        ->putJson(route('property.settings.staff.role.update', [$property, $outsider]), [
            'role_id' => staffRole($property, DefaultRoleEnum::FrontDesk)->id,
        ])
        ->assertNotFound();
});

test('reactivation cannot bring back staff who now work outside the property group', function () {
    $group = PropertyGroup::factory()->create();
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $staff = PropertyTestHelper::addStaff($other, DefaultRoleEnum::FrontDesk);
    PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk, $staff);
    membershipOf($property, $staff)->forceFill(['deactivated_at' => now()])->save();
    $url = route('property.settings.staff.reactivate', [$property, $staff]);

    $this->actingAs($owner)->postJson($url)->assertStatus(422);
    expect(membershipOf($property, $staff)->isActive())->toBeFalse();

    $property->forceFill(['property_group_id' => $group->id])->save();
    $other->forceFill(['property_group_id' => $group->id])->save();
    $this->actingAs($owner)->post($url)->assertRedirect();
    expect(membershipOf($property, $staff)->isActive())->toBeTrue();
});

test('group access is refused for someone who already has a membership', function () {
    $group = PropertyGroup::factory()->create();
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $property->forceFill(['property_group_id' => $group->id])->save();
    $other->forceFill(['property_group_id' => $group->id])->save();
    $owner = PropertyTestHelper::addStaff($property);
    $staff = PropertyTestHelper::addStaff($other, DefaultRoleEnum::FrontDesk);
    PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk, $staff);

    $this->actingAs($owner)
        ->postJson(route('property.settings.staff.access.store', $property), [
            'user_id' => $staff->id,
            'role_id' => staffRole($property, DefaultRoleEnum::FrontDesk)->id,
        ])
        ->assertStatus(422);
});

test('a role change applies on the next request', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)->get(route('property.settings.staff.index', $property))->assertForbidden();
    $this->actingAs($owner)
        ->put(route('property.settings.roles.update', $property), [
            'roles' => [staffRole($property, DefaultRoleEnum::FrontDesk)->id => [PermissionEnum::StaffView->value]],
        ])
        ->assertRedirect();
    $this->actingAs($frontDesk)->get(route('property.settings.staff.index', $property))->assertOk();
});

test('ids that are not numbers answer 404', function (string $id) {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);

    $this->actingAs($owner)->post("/p/{$property->code}/settings/staff/{$id}/deactivate")->assertNotFound();
    $this->actingAs($owner)->delete("/p/{$property->code}/settings/staff/invitations/{$id}")->assertNotFound();
    $this->actingAs($owner)->get("/p/{$property->code}/settings/photos/{$id}")->assertNotFound();
})->with(['abc', '99999999999999999999999']);

test('accepting invitations is rate limited', function () {
    for ($attempt = 1; $attempt <= 6; $attempt++) {
        $this->postJson(route('invitations.accept', ['token' => 'guess']), [])->assertStatus(422);
    }

    $this->postJson(route('invitations.accept', ['token' => 'guess']), [])->assertTooManyRequests();
});
