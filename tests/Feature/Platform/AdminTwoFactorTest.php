<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Platform\AdminTwoFactor;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;

test('admin two-factor is required by default and can only be disabled in local (SEC-09)', function () {
    config(['platform.require_admin_two_factor' => false]);

    // In testing and production, the flag cannot be turned off.
    expect(app(AdminTwoFactor::class)->isRequired())->toBeTrue();

    $this->app->detectEnvironment(fn (): string => 'production');
    expect(app(AdminTwoFactor::class)->isRequired())->toBeTrue();

    // Only local may disable it.
    $this->app->detectEnvironment(fn (): string => 'local');
    expect(app(AdminTwoFactor::class)->isRequired())->toBeFalse();

    config(['platform.require_admin_two_factor' => true]);
    expect(app(AdminTwoFactor::class)->isRequired())->toBeTrue();
});

test('admin two-factor is enforced across password login, passkey login, remember-me, and password reset', function () {
    // 1. Password login: admin WITH 2FA is challenged before signing in.
    $adminWith2fa = User::factory()->admin()->withTwoFactor()->create();

    $this->post(route('login.store'), [
        'email' => $adminWith2fa->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();

    // Password login: admin WITHOUT 2FA is blocked from admin write actions.
    $adminWithout2fa = User::factory()->admin()->create();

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

    // 3. Passkey login: guard login without 2FA still blocks admin writes.
    $this->app['auth']->forgetGuards();
    Auth::guard('web')->login($adminWithout2fa);

    $this->putJson(route('admin.settings.update'), ['require_go_live_approval' => true])
        ->assertForbidden();

    // 4. Password reset: resetting password does not log in or bypass 2FA challenge.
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
