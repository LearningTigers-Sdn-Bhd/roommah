<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Platform\Activity;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

test('invitation stores hashed token, expires in 72 hours, sends encrypted notification, and never logs token', function () {
    Notification::fake();

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDeskRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();

    $this->actingAs($owner)
        ->post(route('property.settings.staff.invitations.store', $property), [
            'email' => 'NewStaff@Hotel.Test',
            'role_id' => $frontDeskRole->id,
        ])
        ->assertRedirect(route('property.settings.staff.invited', $property));

    $invitation = StaffInvitation::query()->where('property_id', $property->id)->firstOrFail();
    expect($invitation->email)->toBe('newstaff@hotel.test')
        ->and((int) round(now()->diffInHours($invitation->expires_at)))->toBe(72);

    $capturedToken = null;

    Notification::assertSentOnDemand(
        StaffInvitationNotification::class,
        function (StaffInvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$capturedToken): bool {
            expect($notification)->toBeInstanceOf(ShouldBeEncrypted::class);
            $capturedToken = $notification->token;

            return $notifiable->routes['mail'] === 'newstaff@hotel.test';
        },
    );

    expect($capturedToken)->toBeString()
        ->and($invitation->token_hash)->toBe(hash('sha256', (string) $capturedToken))
        ->and($invitation->token_hash)->not->toBe($capturedToken);

    $activity = Activity::query()->where('event', 'staff.invited')->firstOrFail();
    expect(json_encode($activity->properties))->not->toContain((string) $capturedToken);
});

test('accepting an invitation uses invitation email, cannot be reused, and refuses expired or revoked links', function () {
    Notification::fake();

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDeskRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();

    $this->actingAs($owner)->post(route('property.settings.staff.invitations.store', $property), [
        'email' => 'alice@hotel.test',
        'role_id' => $frontDeskRole->id,
    ]);

    $token = '';
    Notification::assertSentOnDemand(
        StaffInvitationNotification::class,
        function (StaffInvitationNotification $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        },
    );

    auth()->logout();

    $this->get(route('invitations.show', ['token' => $token]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/accept-invitation')
            ->where('email', 'alice@hotel.test'),
        );

    // Even if a malicious form submits another email, the invitation email is used.
    $this->post(route('invitations.accept', ['token' => $token]), [
        'name' => 'Alice Staff',
        'email' => 'hijack@evil.test',
        'password' => 'StrongPass#12345',
        'password_confirmation' => 'StrongPass#12345',
    ])->assertRedirect(route('dashboard'));

    $alice = User::query()->where('email', 'alice@hotel.test')->first();
    expect($alice)->not->toBeNull()
        ->and(User::query()->where('email', 'hijack@evil.test')->exists())->toBeFalse()
        ->and($alice?->email_verified_at)->not->toBeNull()
        ->and(PropertyMembership::query()->where('property_id', $property->id)->where('user_id', $alice?->id)->exists())->toBeTrue();

    // Token cannot be used a second time.
    auth()->logout();
    $this->get(route('invitations.show', ['token' => $token]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/invitation-unavailable'));

    $this->postJson(route('invitations.accept', ['token' => $token]), [
        'name' => 'Replay',
        'password' => 'StrongPass#12345',
        'password_confirmation' => 'StrongPass#12345',
    ])->assertStatus(422);

    // Expired invitation cannot be accepted.
    $expiredToken = 'expired-token-1234567890';
    StaffInvitation::factory()->create([
        'property_id' => $property->id,
        'email' => 'expired@hotel.test',
        'role_id' => $frontDeskRole->id,
        'token_hash' => hash('sha256', $expiredToken),
        'expires_at' => now()->subMinute(),
    ]);

    $this->postJson(route('invitations.accept', ['token' => $expiredToken]), [
        'name' => 'Late User',
        'password' => 'StrongPass#12345',
        'password_confirmation' => 'StrongPass#12345',
    ])->assertStatus(422);
});

test('existing account email cannot be invited and resend invalidates old token', function () {
    Notification::fake();

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDeskRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();

    User::factory()->create(['email' => 'taken@hotel.test']);

    $this->actingAs($owner)
        ->postJson(route('property.settings.staff.invitations.store', $property), [
            'email' => 'TAKEN@hotel.test',
            'role_id' => $frontDeskRole->id,
        ])
        ->assertStatus(422);

    $this->actingAs($owner)->post(route('property.settings.staff.invitations.store', $property), [
        'email' => 'bob@hotel.test',
        'role_id' => $frontDeskRole->id,
    ]);

    $invitation = StaffInvitation::query()->where('email', 'bob@hotel.test')->firstOrFail();
    $oldHash = $invitation->token_hash;

    $this->actingAs($owner)
        ->post(route('property.settings.staff.invitations.resend', [$property, $invitation]))
        ->assertRedirect(route('property.settings.staff.invited', $property));

    expect($invitation->refresh()->token_hash)->not->toBe($oldHash);

    $this->actingAs($owner)
        ->delete(route('property.settings.staff.invitations.destroy', [$property, $invitation]))
        ->assertRedirect(route('property.settings.staff.invited', $property));

    expect($invitation->refresh()->revoked_at)->not->toBeNull();
});

test('bulk invite is atomic and enforces server-side role guard on every row', function () {
    Notification::fake();

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);

    $ownerRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Owner)->firstOrFail();
    $frontDeskRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();

    User::factory()->create(['email' => 'existing@hotel.test']);

    // One bad row (existing email) saves none.
    $this->actingAs($owner)
        ->postJson(route('property.settings.staff.invitations.bulk', $property), [
            'rows' => [
                ['email' => 'good1@hotel.test', 'role_id' => $frontDeskRole->id],
                ['email' => 'existing@hotel.test', 'role_id' => $frontDeskRole->id],
            ],
        ])
        ->assertStatus(422);

    expect(StaffInvitation::query()->where('property_id', $property->id)->count())->toBe(0);

    // Manager cannot invite Owner via single invite or bulk invite.
    $this->actingAs($manager)
        ->postJson(route('property.settings.staff.invitations.store', $property), [
            'email' => 'escalate@hotel.test',
            'role_id' => $ownerRole->id,
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->postJson(route('property.settings.staff.invitations.bulk', $property), [
            'rows' => [
                ['email' => 'ok@hotel.test', 'role_id' => $frontDeskRole->id],
                ['email' => 'escalate@hotel.test', 'role_id' => $ownerRole->id],
            ],
        ])
        ->assertForbidden();

    expect(StaffInvitation::query()->where('property_id', $property->id)->count())->toBe(0);

    // Custom role with staff.manage only cannot invite Manager (which has settings.manage).
    $recruiterRole = Role::query()->create(['property_id' => $property->id, 'name' => 'Recruiter', 'guard_name' => 'web']);
    $recruiterRole->permissions()->attach(Permission::query()->where('name', PermissionEnum::StaffManage->value)->value('id'));
    $recruiter = PropertyTestHelper::addStaff($property, $recruiterRole);
    $managerRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Manager)->firstOrFail();

    $this->actingAs($recruiter)
        ->postJson(route('property.settings.staff.invitations.store', $property), [
            'email' => 'boss@hotel.test',
            'role_id' => $managerRole->id,
        ])
        ->assertForbidden();

    // Valid bulk invite succeeds.
    $this->actingAs($owner)
        ->post(route('property.settings.staff.invitations.bulk', $property), [
            'rows' => [
                ['email' => 'one@hotel.test', 'role_id' => $frontDeskRole->id],
                ['email' => 'two@hotel.test', 'role_id' => $frontDeskRole->id],
            ],
        ])
        ->assertRedirect(route('property.settings.staff.invited', $property));

    expect(StaffInvitation::query()->where('property_id', $property->id)->count())->toBe(2);
});
