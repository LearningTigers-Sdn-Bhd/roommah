<?php

declare(strict_types=1);

use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('admin replaces an expired or wrong owner invitation and the old link stops working', function () {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = PropertyTestHelper::createProperty();

    $this->actingAs($admin)
        ->post(route('admin.properties.owner.invite', $property), ['owner_email' => 'wrong@hotel.test'])
        ->assertRedirect(route('admin.properties.owner.show', $property));
    $wrong = StaffInvitation::query()->where('email', 'wrong@hotel.test')->firstOrFail();

    $this->travel(80)->hours();

    // The same address again is a resend.
    $this->actingAs($admin)
        ->post(route('admin.properties.owner.invite', $property), ['owner_email' => 'Wrong@hotel.test'])
        ->assertRedirect();
    $this->actingAs($admin)
        ->post(route('admin.properties.owner.invite', $property), ['owner_email' => 'right@hotel.test'])
        ->assertRedirect();

    expect($wrong->refresh()->isOpen())->toBeFalse()
        ->and($property->staffInvitations()->open()->pluck('email')->all())->toBe(['right@hotel.test']);
    Notification::assertSentOnDemandTimes(StaffInvitationNotification::class, 3);

    $this->actingAs($admin)
        ->get(route('admin.properties.owner.show', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/properties/owner')
            ->where('hasOwner', false)
            ->where('invitation.email', 'right@hotel.test')
            ->missing('invitation.token_hash'));
});

test('first owner invitation is refused once an owner joined or the email has an account', function () {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = PropertyTestHelper::createProperty();
    User::factory()->create(['email' => 'taken@hotel.test']);

    $this->actingAs($admin)->post(route('admin.properties.owner.invite', $property), ['owner_email' => 'first@hotel.test']);

    // A refusal keeps the earlier invitation working.
    $this->actingAs($admin)
        ->postJson(route('admin.properties.owner.invite', $property), ['owner_email' => 'taken@hotel.test'])
        ->assertStatus(422);
    expect($property->staffInvitations()->open()->pluck('email')->all())->toBe(['first@hotel.test']);

    PropertyTestHelper::addStaff($property);
    $this->actingAs($admin)
        ->postJson(route('admin.properties.owner.invite', $property), ['owner_email' => 'second@hotel.test'])
        ->assertStatus(422);
});

test('first owner invitation needs an admin with two-factor', function () {
    config()->set('platform.require_admin_2fa', true);
    $property = PropertyTestHelper::createProperty();
    $url = route('admin.properties.owner.invite', $property);

    $this->actingAs(PropertyTestHelper::addStaff($property))->postJson($url, ['owner_email' => 'a@hotel.test'])->assertNotFound();
    $this->actingAs(User::factory()->admin()->create())->postJson($url, ['owner_email' => 'a@hotel.test'])->assertForbidden();

    expect(StaffInvitation::query()->count())->toBe(0);
});
