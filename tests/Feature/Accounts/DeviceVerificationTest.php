<?php

declare(strict_types=1);

use App\Actions\Accounts\ConfirmNewDeviceSignIn;
use App\Actions\Fortify\RedirectIfTwoFactorOrNewDevice;
use App\Models\Accounts\EmailOtp;
use App\Models\Accounts\UserTrustedDevice;
use App\Models\User;
use App\Notifications\Accounts\NewDeviceCodeNotification;
use App\Services\Accounts\NewDeviceCodes;
use App\Services\Accounts\TrustedDevices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

test('new device sign-in emails a hashed code, verifies it, and trusts the browser', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'aina@example.com']);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('login.otp.show'));

    $this->assertGuest();

    $code = null;
    Notification::assertSentTo($user, NewDeviceCodeNotification::class, function (NewDeviceCodeNotification $notification) use (&$code): bool {
        $code = $notification->code;

        return preg_match('/^\d{6}$/', $code) === 1;
    });

    $otp = EmailOtp::query()->whereBelongsTo($user)->sole();
    expect($otp->code_hash)->not->toBe($code);

    $this->get(route('login.otp.show'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/verify-device')
            ->where('email', 'a***@example.com')
            ->where('resendInSeconds', NewDeviceCodes::RESEND_SECONDS),
        );

    $verifyResponse = $this->post(route('login.otp.store'), ['code' => $code]);

    $verifyResponse->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    expect(EmailOtp::query()->whereBelongsTo($user)->exists())->toBeFalse();

    $deviceCookie = $verifyResponse->getCookie(TrustedDevices::COOKIE);
    expect($deviceCookie)->not->toBeNull();

    $trusted = UserTrustedDevice::query()->whereBelongsTo($user)->sole();
    expect($trusted->token_hash)->toBe(hash('sha256', (string) $deviceCookie->getValue()));

    // Signing out and back in on the same trusted browser skips the code and extends trust.
    $this->post(route('logout'));
    $this->travel(10)->days();

    $this->withCookie(TrustedDevices::COOKIE, (string) $deviceCookie->getValue())
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($trusted->fresh()->expires_at->equalTo(now()->addDays(TrustedDevices::TRUST_DAYS)))->toBeTrue();
});

test('another user on the same trusted browser still gets a new-device code', function () {
    Notification::fake();

    $first = User::factory()->create();
    $second = User::factory()->create();
    $token = Str::random(40);

    UserTrustedDevice::factory()->create([
        'user_id' => $first->id,
        'token_hash' => hash('sha256', $token),
    ]);

    $this->withCookie(TrustedDevices::COOKIE, $token)
        ->post(route('login.store'), [
            'email' => $second->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('login.otp.show'));

    $this->assertGuest();
    Notification::assertSentTo($second, NewDeviceCodeNotification::class);
});

test('expired, reused, guessed, and throttled codes are refused', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('login.otp.show'));

    $code = null;
    Notification::assertSentTo($user, NewDeviceCodeNotification::class, function (NewDeviceCodeNotification $n) use (&$code): bool {
        $code = $n->code;

        return true;
    });

    // Five wrong attempts exhaust the code.
    $wrong = $code === '000000' ? '111111' : '000000';

    for ($i = 0; $i < NewDeviceCodes::MAX_ATTEMPTS; $i++) {
        $this->post(route('login.otp.store'), ['code' => $wrong])
            ->assertSessionHasErrors('code');
    }

    // Even the right code now fails.
    $this->post(route('login.otp.store'), ['code' => $code])
        ->assertSessionHasErrors('code');

    $this->assertGuest();

    // Hitting the route rate limit (10/min) returns 429.
    for ($i = 0; $i < 4; $i++) {
        $this->post(route('login.otp.store'), ['code' => $wrong]);
    }

    $this->post(route('login.otp.store'), ['code' => $wrong])
        ->assertStatus(429);
});

test('expired code is refused and resend respects the 60-second cooldown', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('login.otp.show'));

    $firstCode = null;
    Notification::assertSentTo($user, NewDeviceCodeNotification::class, function (NewDeviceCodeNotification $n) use (&$firstCode): bool {
        $firstCode = $n->code;

        return true;
    });

    // Immediate resend is blocked by cooldown.
    $this->post(route('login.otp.resend'))->assertRedirect();
    Notification::assertSentToTimes($user, NewDeviceCodeNotification::class, 1);

    // Expire the first code.
    $this->travel(NewDeviceCodes::VALID_MINUTES + 1)->minutes();

    $this->post(route('login.otp.store'), ['code' => $firstCode])
        ->assertSessionHasErrors('code');

    $this->assertGuest();

    // Resend now succeeds with a fresh code.
    $this->post(route('login.otp.resend'))->assertRedirect();
    Notification::assertSentToTimes($user, NewDeviceCodeNotification::class, 2);
});

test('deactivated user cannot finish pending new-device verification', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('login.otp.show'));

    $code = null;
    Notification::assertSentTo($user, NewDeviceCodeNotification::class, function (NewDeviceCodeNotification $n) use (&$code): bool {
        $code = $n->code;

        return true;
    });

    $user->forceFill(['deactivated_at' => now()])->save();

    $this->post(route('login.otp.store'), ['code' => $code])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

test('config flag can only disable new-device check in local, never in production or testing', function () {
    $user = User::factory()->create();

    config(['auth.new_device_check' => false]);

    // In testing (non-local), disabling the config flag has no effect.
    expect(app(TrustedDevices::class)->isEnabled())->toBeTrue()
        ->and(app(TrustedDevices::class)->requiresCheck($user))->toBeTrue();

    // In production, disabling the config flag also has no effect.
    $this->app->detectEnvironment(fn (): string => 'production');
    expect(app(TrustedDevices::class)->isEnabled())->toBeTrue();

    // Only in local may the flag disable the check.
    $this->app->detectEnvironment(fn (): string => 'local');
    expect(app(TrustedDevices::class)->isEnabled())->toBeFalse()
        ->and(app(TrustedDevices::class)->requiresCheck($user))->toBeFalse();

    config(['auth.new_device_check' => true]);
    expect(app(TrustedDevices::class)->isEnabled())->toBeTrue();
});

test('verify-device routes redirect to login when no sign-in is pending', function () {
    $this->get(route('login.otp.show'))->assertRedirect(route('login'));
    $this->post(route('login.otp.store'), ['code' => '123456'])->assertRedirect(route('login'));
    $this->post(route('login.otp.resend'))->assertRedirect(route('login'));

    expect(session()->has(RedirectIfTwoFactorOrNewDevice::SESSION_USER_KEY))->toBeFalse();
});

test('a browser whose trust has expired needs a new code', function () {
    Notification::fake();

    $user = User::factory()->create();
    $token = Str::random(40);

    UserTrustedDevice::factory()->create([
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->subMinute(),
    ]);

    $this->withCookie(TrustedDevices::COOKIE, $token)
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('login.otp.show'));

    $this->assertGuest();
});

test('a code that another request just used is refused', function () {
    $user = User::factory()->create();

    EmailOtp::query()->create([
        'user_id' => $user->id,
        'code_hash' => Hash::make('123456'),
        'attempts' => 0,
        'expires_at' => now()->addMinutes(5),
        'created_at' => now(),
    ]);

    // Stands in for a second request that uses the code between check and delete.
    Hash::shouldReceive('check')->once()->andReturnUsing(function () use ($user): bool {
        DB::table('email_otps')->where('user_id', $user->id)->delete();

        return true;
    });

    expect(app(ConfirmNewDeviceSignIn::class)($user, '123456', false, request()))->toBeFalse();
    $this->assertGuest();
});
