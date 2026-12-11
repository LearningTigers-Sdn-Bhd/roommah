<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

test('deactivated user cannot sign in with password', function () {
    $user = User::factory()->deactivated()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('deactivated user is refused passkey login', function () {
    $active = User::factory()->create();
    $deactivated = User::factory()->deactivated()->create();

    $activePasskey = new Passkey;
    $activePasskey->setRelation('user', $active);

    $deactivatedPasskey = new Passkey;
    $deactivatedPasskey->setRelation('user', $deactivated);

    $request = Request::create('/passkeys/login', 'POST');

    expect(Passkeys::allowsLogin($request, $activePasskey))->toBeTrue()
        ->and(Passkeys::allowsLogin($request, $deactivatedPasskey))->toBeFalse();
});

test('deactivated user is signed out immediately on their next web request', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();

    $user->forceFill(['deactivated_at' => now()])->save();

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $this->assertGuest();
});

test('deactivated user presenting a remember-me cookie is signed out immediately', function () {
    $user = User::factory()->withoutDeviceCheck()->create();

    $loginResponse = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => 'on',
    ]);

    $loginResponse->assertRedirect(route('dashboard'));

    $recallerName = Auth::guard('web')->getRecallerName();
    $recallerCookie = $loginResponse->getCookie($recallerName, false);
    expect($recallerCookie)->not->toBeNull();

    $user->forceFill(['deactivated_at' => now()])->save();

    // Simulate a fresh session carrying only the remember-me cookie.
    $this->app['auth']->forgetGuards();

    $this->withUnencryptedCookie($recallerName, (string) $recallerCookie->getValue())
        ->withSession([])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('deactivated user cannot reset their password', function () {
    $user = User::factory()->deactivated()->create();
    $token = Password::broker()->createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'NewValidPassword123!',
        'password_confirmation' => 'NewValidPassword123!',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});
