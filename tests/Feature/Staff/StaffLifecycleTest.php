<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use Tests\Support\PropertyTestHelper;

test('staff routes enforce 404 for another property and 403 without permission', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $frontDeskA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);
    $staffB = PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::FrontDesk);
    $roleB = Role::query()->where('property_id', $propertyB->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();
    $inviteB = StaffInvitation::factory()->create(['property_id' => $propertyB->id, 'role_id' => $roleB->id]);

    // Another property -> 404.
    $this->actingAs($ownerA)->get(route('property.settings.staff.index', $propertyB))->assertNotFound();
    $this->actingAs($ownerA)->get(route('property.settings.staff.deactivated', $propertyB))->assertNotFound();
    $this->actingAs($ownerA)->get(route('property.settings.staff.invited', $propertyB))->assertNotFound();
    $this->actingAs($ownerA)->put(route('property.settings.staff.role.update', [$propertyB, $staffB]), ['role_id' => $roleB->id])->assertNotFound();
    $this->actingAs($ownerA)->post(route('property.settings.staff.deactivate', [$propertyB, $staffB]))->assertNotFound();
    $this->actingAs($ownerA)->post(route('property.settings.staff.reactivate', [$propertyB, $staffB]))->assertNotFound();
    $this->actingAs($ownerA)->post(route('property.settings.staff.invitations.resend', [$propertyA, $inviteB]))->assertNotFound();
    $this->actingAs($ownerA)->delete(route('property.settings.staff.invitations.destroy', [$propertyA, $inviteB]))->assertNotFound();

    // No permission -> 403.
    $this->actingAs($frontDeskA)->get(route('property.settings.staff.index', $propertyA))->assertForbidden();
    $this->actingAs($frontDeskA)->get(route('property.settings.staff.deactivated', $propertyA))->assertForbidden();
    $this->actingAs($frontDeskA)->get(route('property.settings.staff.invited', $propertyA))->assertForbidden();
    $this->actingAs($frontDeskA)->put(route('property.settings.staff.role.update', [$propertyA, $ownerA]), ['role_id' => $roleB->id])->assertForbidden();
    $this->actingAs($frontDeskA)->post(route('property.settings.staff.deactivate', [$propertyA, $ownerA]))->assertForbidden();
    $this->actingAs($frontDeskA)->post(route('property.settings.staff.invitations.store', $propertyA), ['email' => 'x@y.z', 'role_id' => $roleB->id])->assertForbidden();
});

test('last active owner cannot be lost via role change, deactivation, or profile deletion', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $managerRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Manager)->firstOrFail();

    // 1. Owner cannot change their own role.
    $this->actingAs($owner)
        ->putJson(route('property.settings.staff.role.update', [$property, $owner]), ['role_id' => $managerRole->id])
        ->assertForbidden();

    // 2. Manager cannot demote or deactivate Owner.
    $this->actingAs($manager)
        ->putJson(route('property.settings.staff.role.update', [$property, $owner]), ['role_id' => $managerRole->id])
        ->assertForbidden();

    $this->actingAs($manager)
        ->postJson(route('property.settings.staff.deactivate', [$property, $owner]))
        ->assertForbidden();

    // 3. Profile page deletion is refused for anyone with a membership.
    $this->actingAs($owner)
        ->deleteJson(route('profile.destroy'), ['password' => 'password'])
        ->assertStatus(422);

    $this->actingAs($manager)
        ->deleteJson(route('profile.destroy'), ['password' => 'password'])
        ->assertStatus(422);

    expect($owner->fresh())->not->toBeNull()
        ->and($manager->fresh())->not->toBeNull();

    // 4. With a second Owner, the first Owner CAN be demoted or deactivated.
    $secondOwner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $this->actingAs($secondOwner)
        ->put(route('property.settings.staff.role.update', [$property, $owner]), ['role_id' => $managerRole->id])
        ->assertRedirect(route('property.settings.staff.index', $property));
});

test('deactivation is per property and only deactivates account when no active membership remains', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $ownerB = PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner);

    $sharedStaff = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);
    PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::FrontDesk, $sharedStaff);

    // Deactivate at A -> membership at A deactivated, account stays active because B is active!
    $this->actingAs($ownerA)
        ->post(route('property.settings.staff.deactivate', [$propertyA, $sharedStaff]))
        ->assertRedirect(route('property.settings.staff.index', $propertyA));

    expect($sharedStaff->refresh()->deactivated_at)->toBeNull()
        ->and(PropertyMembership::query()->where('property_id', $propertyA->id)->where('user_id', $sharedStaff->id)->firstOrFail()->isActive())->toBeFalse()
        ->and(PropertyMembership::query()->where('property_id', $propertyB->id)->where('user_id', $sharedStaff->id)->firstOrFail()->isActive())->toBeTrue();

    // Deactivate at B -> no active memberships left -> user account deactivated too!
    $this->actingAs($ownerB)
        ->post(route('property.settings.staff.deactivate', [$propertyB, $sharedStaff]))
        ->assertRedirect(route('property.settings.staff.index', $propertyB));

    expect($sharedStaff->refresh()->deactivated_at)->not->toBeNull();

    // Reactivate at A -> restores membership at A and user account!
    $this->actingAs($ownerA)
        ->post(route('property.settings.staff.reactivate', [$propertyA, $sharedStaff]))
        ->assertRedirect(route('property.settings.staff.deactivated', $propertyA));

    expect($sharedStaff->refresh()->deactivated_at)->toBeNull()
        ->and(PropertyMembership::query()->where('property_id', $propertyA->id)->where('user_id', $sharedStaff->id)->firstOrFail()->isActive())->toBeTrue();
});
