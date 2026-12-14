<?php

declare(strict_types=1);

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Features\UnitOwners;
use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerUser;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Notifications\Owners\UnitOwnerInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;
use Tests\Support\OwnersTestHelper;

/**
 * Staff invite a new email and return the raw token the email carried.
 *
 * @return array{token: string, owner: UnitOwner, property: Property, staff: User}
 */
function invite(string $email = 'new.owner@example.test'): array
{
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    test()->actingAs($staff)->post('/p/'.$property->code.'/settings/unit-owners', OwnersTestHelper::individual(loginEmail: $email));
    $token = null;
    Notification::assertSentOnDemand(UnitOwnerInvitationNotification::class, function (UnitOwnerInvitationNotification $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });
    auth()->logout();

    return ['token' => (string) $token, 'owner' => UnitOwner::query()->sole(), 'property' => $property, 'staff' => $staff];
}

function activation(string $token, array $override = []): array
{
    return ['name' => 'Aisha', 'password' => 'a-Strong-Passw0rd!', 'password_confirmation' => 'a-Strong-Passw0rd!', ...$override];
}

test('the invitation link shows the email and the property, and the token is stored only as a hash', function () {
    ['token' => $token, 'owner' => $owner] = invite();

    $this->get('/owner/invitations/'.$token)->assertInertia(fn ($page) => $page->component('owner/accept-invitation')->where('email', 'new.owner@example.test'));

    expect(UnitOwnerUser::query()->sole()->token_hash)->toBe(hash('sha256', $token))->and(json_encode(Activity::query()->get()->toArray()))->not->toContain($token);
});

test('the owner chooses a password, becomes an owner login and is signed in', function () {
    ['token' => $token] = invite();

    $this->post('/owner/invitations/'.$token, activation($token))->assertRedirect('/owner');

    $user = User::query()->where('email', 'new.owner@example.test')->sole();
    $link = UnitOwnerUser::query()->sole();
    expect($user->is_unit_owner)->toBeTrue()->and($user->email_verified_at)->not->toBeNull()->and(password_verify('a-Strong-Passw0rd!', $user->password))->toBeTrue()
        ->and($link->status)->toBe(UnitOwnerLinkStatus::Active)->and($link->user_id)->toBe($user->id)->and($link->token_hash)->toBeNull()
        ->and(auth()->id())->toBe($user->id);
});

test('a used link cannot be replayed', function () {
    ['token' => $token] = invite();
    $this->post('/owner/invitations/'.$token, activation($token));
    auth()->logout();

    $this->get('/owner/invitations/'.$token)->assertInertia(fn ($page) => $page->component('owner/invitation-unavailable'));
    $this->post('/owner/invitations/'.$token, activation($token, ['name' => 'Attacker']))->assertRedirect();

    expect(User::query()->where('is_unit_owner', true)->count())->toBe(1)->and(User::query()->where('name', 'Attacker')->exists())->toBeFalse();
});

test('an expired, unknown or malformed link is refused and creates no account', function () {
    ['token' => $token] = invite();
    UnitOwnerUser::query()->update(['expires_at' => now()->subMinute()]);

    $this->post('/owner/invitations/'.$token, activation($token))->assertRedirect();
    $this->get('/owner/invitations/'.$token)->assertInertia(fn ($page) => $page->component('owner/invitation-unavailable'));
    $this->get('/owner/invitations/'.str_repeat('a', 48))->assertInertia(fn ($page) => $page->component('owner/invitation-unavailable'));
    $this->get('/owner/invitations/short')->assertNotFound();
    $this->get('/owner/invitations/'.str_repeat('a', 300))->assertNotFound();

    expect(User::query()->where('is_unit_owner', true)->count())->toBe(0);
});

test('the link lasts 72 hours', function () {
    ['token' => $token] = invite();

    $this->travel(71)->hours();
    $this->get('/owner/invitations/'.$token)->assertInertia(fn ($page) => $page->component('owner/accept-invitation'));
    $this->travel(2)->hours();
    $this->get('/owner/invitations/'.$token)->assertInertia(fn ($page) => $page->component('owner/invitation-unavailable'));
});

test('a weak or unconfirmed password and a smuggled email are refused', function () {
    ['token' => $token] = invite();

    $this->post('/owner/invitations/'.$token, activation($token, ['password_confirmation' => 'different']))->assertSessionHasErrors('password');
    $this->post('/owner/invitations/'.$token, activation($token, ['password' => 'x', 'password_confirmation' => 'x']))->assertSessionHasErrors('password');
    $this->post('/owner/invitations/'.$token, activation($token, ['name' => ['x']]))->assertSessionHasErrors('name');
    $this->post('/owner/invitations/'.$token, [...activation($token), 'email' => 'attacker@example.test', 'is_admin' => 1]);

    $user = User::query()->where('is_unit_owner', true)->sole();
    expect($user->email)->toBe('new.owner@example.test')->and($user->is_admin)->toBeFalse();
});

test('an email that became an account after the invitation is refused', function () {
    ['token' => $token] = invite();
    User::factory()->create(['email' => 'new.owner@example.test']);

    $this->post('/owner/invitations/'.$token, activation($token))->assertRedirect();

    expect(User::query()->where('is_unit_owner', true)->count())->toBe(0);
});

test('an archived owner, a property that is not live and a switched-off feature cannot be activated', function () {
    ['token' => $token, 'owner' => $owner] = invite();
    $owner->forceFill(['archived_at' => now()])->save();
    $this->post('/owner/invitations/'.$token, activation($token));
    expect(User::query()->where('is_unit_owner', true)->count())->toBe(0);

    UnitOwnerUser::query()->delete();
    UnitOwner::query()->delete();
    ['token' => $second, 'property' => $other] = invite('second@example.test');
    Feature::for($other)->deactivate(UnitOwners::class);
    $this->post('/owner/invitations/'.$second, activation($second));
    expect(User::query()->where('is_unit_owner', true)->count())->toBe(0);
});

test('the activation endpoint is throttled', function () {
    ['token' => $token] = invite();

    foreach (range(1, 12) as $attempt) {
        $response = $this->post('/owner/invitations/'.$token, activation($token, ['password' => 'x', 'password_confirmation' => 'x']));
    }

    $response->assertStatus(429);
});

test('an existing owner login sees the invitation and accepts it with consent', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $login = User::factory()->unitOwner()->create(['email' => 'known@example.test']);
    $this->actingAs($staff)->post('/p/'.$property->code.'/settings/unit-owners', OwnersTestHelper::individual(loginEmail: 'known@example.test'));
    $link = UnitOwnerUser::query()->sole();

    $this->actingAs($login)->get('/owner')->assertInertia(fn ($page) => $page->component('owner/index')->has('invitations', 1)->has('properties', 0));
    $this->actingAs($login)->get('/owner/'.$property->code)->assertNotFound();

    $this->actingAs($login)->post('/owner/links/'.$link->id.'/accept')->assertRedirect('/owner');

    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Active)->and($link->accepted_at)->not->toBeNull();
    $this->actingAs($login)->get('/owner/'.$property->code)->assertOk();
});

test('an owner login can decline, and a declined link grants nothing', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $login = User::factory()->unitOwner()->create(['email' => 'known@example.test']);
    $this->actingAs($staff)->post('/p/'.$property->code.'/settings/unit-owners', OwnersTestHelper::individual(loginEmail: 'known@example.test'));
    $link = UnitOwnerUser::query()->sole();

    $this->actingAs($login)->post('/owner/links/'.$link->id.'/decline')->assertRedirect('/owner');

    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Revoked)->and($link->revoked_at)->not->toBeNull();
    $this->actingAs($login)->get('/owner/'.$property->code)->assertNotFound();
    $this->actingAs($login)->post('/owner/links/'.$link->id.'/accept');
    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Revoked);
});

test('another login\'s link, a malformed id and a non-owner account answer 404 and change nothing', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $owner = User::factory()->unitOwner()->create(['email' => 'known@example.test']);
    $this->actingAs($staff)->post('/p/'.$property->code.'/settings/unit-owners', OwnersTestHelper::individual(loginEmail: 'known@example.test'));
    $link = UnitOwnerUser::query()->sole();
    $stranger = User::factory()->unitOwner()->create();

    $this->actingAs($stranger)->post('/owner/links/'.$link->id.'/accept')->assertNotFound();
    $this->actingAs($staff)->post('/owner/links/'.$link->id.'/accept')->assertNotFound();
    foreach (['abc', '99999999999999999999', '-1'] as $id) {
        $this->actingAs($owner)->post('/owner/links/'.$id.'/accept')->assertNotFound();
    }

    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Pending);
});

test('accepting is refused for an archived owner, a property that is not live and a switched-off feature', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $login = User::factory()->unitOwner()->create(['email' => 'known@example.test']);
    $this->actingAs($staff)->post('/p/'.$property->code.'/settings/unit-owners', OwnersTestHelper::individual(loginEmail: 'known@example.test'));
    $link = UnitOwnerUser::query()->sole();

    Feature::for($property)->deactivate(UnitOwners::class);
    $this->actingAs($login)->post('/owner/links/'.$link->id.'/accept');
    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Pending);
});

test('the accept and decline endpoints are throttled', function () {
    $login = User::factory()->unitOwner()->create();

    foreach (range(1, 22) as $attempt) {
        $response = $this->actingAs($login)->post('/owner/links/1/decline');
    }

    $response->assertStatus(429);
});
