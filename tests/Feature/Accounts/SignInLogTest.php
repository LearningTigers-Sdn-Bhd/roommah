<?php

declare(strict_types=1);

use App\Enums\Accounts\SignInResult;
use App\Models\Accounts\SignInEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('successful sign-in writes an encrypted sign-in event and tracks activity and sign-out', function () {
    $user = User::factory()->withoutDeviceCheck()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
        ->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36',
            'CF-IPCountry' => 'MY',
            'cf-ipcity' => 'Kota Kinabalu',
            'cf-region' => 'Sabah',
            'X-Client-ASN' => '4788',
        ])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('dashboard'));

    $event = SignInEvent::query()->sole();
    $rawIp = DB::table('sign_in_events')->where('id', $event->id)->value('ip_address');

    expect($event->user_id)->toBe($user->id)
        ->and($event->result)->toBe(SignInResult::Succeeded)
        ->and($event->ip_address)->toBe('203.0.113.42')
        ->and($rawIp)->not->toBe('203.0.113.42')
        ->and($event->ip_address_hash)->toBe(SignInEvent::hashIp('203.0.113.42'))
        ->and($event->country_code)->toBe('MY')
        ->and($event->city)->toBe('Kota Kinabalu')
        ->and($event->region)->toBe('Sabah')
        ->and($event->asn)->toBe(4788)
        ->and($event->os)->toBe('macOS')
        ->and($event->browser)->toBe('Chrome')
        ->and($event->last_active_at)->not->toBeNull()
        ->and($event->signed_out_at)->toBeNull();

    $initialActiveAt = $event->last_active_at;

    // Partial Inertia reload after 2 minutes must not touch last_active_at.
    $this->travel(2)->minutes();
    $this->get(route('dashboard'), ['X-Inertia-Partial-Data' => 'auth'])
        ->assertOk();

    expect($event->fresh()->last_active_at->equalTo($initialActiveAt))->toBeTrue();

    // Full request updates last_active_at.
    $this->flushHeaders()
        ->get(route('dashboard'))
        ->assertOk();
    expect($event->fresh()->last_active_at->greaterThan($initialActiveAt))->toBeTrue();

    // Sign-out marks signed_out_at.
    $this->post(route('logout'))->assertRedirect(route('home'));
    expect($event->fresh()->signed_out_at)->not->toBeNull();
});

test('failed sign-ins and lockouts are recorded in the sign-in log', function () {
    $user = User::factory()->create();

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    // 6th attempt within the minute triggers the login rate limiter lockout.
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertStatus(429);

    expect(SignInEvent::query()->where('user_id', $user->id)->where('result', SignInResult::Failed)->count())->toBe(5)
        ->and(SignInEvent::query()->where('user_id', $user->id)->where('result', SignInResult::LockedOut)->count())->toBe(1);
});

test('prune command deletes sign-in events older than 90 days and is idempotent', function () {
    $old = SignInEvent::factory()->create(['occurred_at' => now()->subDays(91)]);
    $recent = SignInEvent::factory()->create(['occurred_at' => now()->subDays(89)]);

    $this->artisan('accounts:prune-sign-in-events')
        ->expectsOutput('Pruned 1 sign-in event(s).')
        ->assertSuccessful();

    expect(SignInEvent::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(SignInEvent::query()->whereKey($recent->id)->exists())->toBeTrue();

    // Running twice deletes nothing more.
    $this->artisan('accounts:prune-sign-in-events')
        ->expectsOutput('Pruned 0 sign-in event(s).')
        ->assertSuccessful();
});

test('a wrong two-factor code is recorded in the sign-in log', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'wrong-code']);

    $this->assertGuest();
    expect(SignInEvent::query()->sole()->result)->toBe(SignInResult::TwoFactorFailed)
        ->and(SignInEvent::query()->sole()->user_id)->toBe($user->id);
});
