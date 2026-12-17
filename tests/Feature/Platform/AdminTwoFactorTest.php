<?php

declare(strict_types=1);

use App\Actions\Platform\InvitePlatformAdmin;
use App\Models\User;
use App\Notifications\Accounts\NewDeviceCodeNotification;
use App\Services\Platform\AdminTwoFactor;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;

test('the two-factor switch is off unless the environment turns it on (D-052)', function () {
    $admin = User::factory()->admin()->create();

    expect(app(AdminTwoFactor::class)->isMissingFor($admin))->toBeTrue();

    config(['platform.require_admin_two_factor' => false]);
    expect(app(AdminTwoFactor::class)->isMissingFor($admin))->toBeFalse();
});

test('with the switch off an admin without two-factor can write, open Horizon and is only reminded', function () {
    config(['platform.require_admin_two_factor' => false]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), ['require_go_live_approval' => true])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('inertia.flash_data.toast.type', 'error');

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue();

    $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('adminRequiresTwoFactor', false)
        ->where('adminTwoFactorReminder', true));
});

test('admin two-factor is enforced across password login, remember-me, and password reset', function () {
    // 1. Password login: admin WITH 2FA is challenged before signing in.
    $adminWith2fa = User::factory()->admin()->withTwoFactor()->create();

    $this->post(route('login.store'), [
        'email' => $adminWith2fa->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();

    // Password login: admin WITHOUT 2FA is blocked from admin write actions.
    $adminWithout2fa = User::factory()->admin()->withoutDeviceCheck()->create();

    $loginResponse = $this->post(route('login.store'), [
        'email' => $adminWithout2fa->email,
        'password' => 'password',
        'remember' => 'on',
    ]);

    $loginResponse->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($adminWithout2fa);

    $this->from(route('admin.settings.edit'))
        ->put(route('admin.settings.update'), ['require_go_live_approval' => true])
        ->assertRedirect(route('admin.settings.edit'))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->putJson(route('admin.settings.update'), ['require_go_live_approval' => true])
        ->assertForbidden();

    // 2. Remember-me cookie: restoring the session still blocks admin writes without 2FA.
    $recallerName = Auth::guard('web')->getRecallerName();
    $recallerCookie = $loginResponse->getCookie($recallerName, false);
    expect($recallerCookie)->not->toBeNull();

    $this->app['auth']->forgetGuards();

    $this->withUnencryptedCookie($recallerName, (string) $recallerCookie->getValue())
        ->withSession([])
        ->putJson(route('admin.settings.update'), ['require_go_live_approval' => true])
        ->assertForbidden();

    // 3. Password reset: resetting password does not log in or bypass 2FA challenge.
    $this->post(route('logout'));
    $token = Password::broker()->createToken($adminWith2fa);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $adminWith2fa->email,
        'password' => 'NewAdminPassword123!',
        'password_confirmation' => 'NewAdminPassword123!',
    ])->assertRedirect(route('login'));

    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $adminWith2fa->email,
        'password' => 'NewAdminPassword123!',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
});

test('an admin is never asked for the emailed new-device code (D-052)', function () {
    Notification::fake();

    $admin = app(InvitePlatformAdmin::class)('New Admin', 'new-admin@example.com');
    $admin->forceFill(['password' => 'password'])->save();

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($admin);
    Notification::assertNotSentTo($admin, NewDeviceCodeNotification::class);
});

test('a passkey sign-in still blocks admin writes without two-factor', function () {
    $admin = User::factory()->admin()->create();

    // The signature check is the package's job; everything after it is real.
    $passkey = (new Passkey)->setRelation('user', $admin);
    $this->mock(VerifyPasskey::class)->shouldReceive('__invoke')->once()->andReturn($passkey);

    $this->getJson(route('passkey.login-options'))->assertOk();

    $encode = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    $id = $encode('credential-id');

    $this->postJson(route('passkey.login'), ['credential' => [
        'id' => $id,
        'rawId' => $id,
        'type' => 'public-key',
        'response' => [
            'clientDataJSON' => $encode((string) json_encode([
                'type' => 'webauthn.get',
                'challenge' => $encode('challenge'),
                'origin' => 'http://localhost',
            ])),
            'authenticatorData' => $encode(str_repeat("\0", 32)."\x05".str_repeat("\0", 4)),
            'signature' => $encode('signature'),
            'userHandle' => null,
        ],
    ]])->assertSuccessful();

    $this->assertAuthenticatedAs($admin);

    $this->putJson(route('admin.settings.update'), ['require_go_live_approval' => true])
        ->assertForbidden();
});

test('only admins share whether platform writes require two-factor setup', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('adminRequiresTwoFactor', true));
    // Account pages share it too, so an admin keeps the admin menu there. Other people never get it.
    $this->get(route('account.inbox.index'))->assertInertia(fn (Assert $page) => $page->where('adminRequiresTwoFactor', true));
    $this->actingAs(User::factory()->create())->get(route('account.inbox.index'))->assertInertia(fn (Assert $page) => $page->where('adminRequiresTwoFactor', null));
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->get(route('admin.admins.index'))
        ->assertInertia(fn (Assert $page) => $page->where('adminRequiresTwoFactor', false));
});

test('an admin without two-factor cannot invite or remove admins', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson(route('admin.admins.store'), ['name' => 'Nope', 'email' => 'nope@example.com'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->deleteJson(route('admin.admins.destroy', $other))
        ->assertForbidden();

    expect(User::query()->where('email', 'nope@example.com')->exists())->toBeFalse()
        ->and($other->fresh()->is_admin)->toBeTrue();
});
