<?php

declare(strict_types=1);

use App\Models\Property\Property;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Accounts\NewDeviceCodeNotification;
use App\Services\Staff\PropertyOwners;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->freezeSecond();
    Notification::fake();
    $this->admin = User::factory()->admin()->withTwoFactor()->create();
    $this->payload = ['name' => 'Sunset Villa', 'type' => 'homestay', 'owner_name' => 'Aina', 'owner_email' => 'Aina@Villa.test', 'setup_method' => 'password', 'password' => 'New-Owner-123', 'password_confirmation' => 'New-Owner-123'];
});

test('prepared owner must verify email and replace the initial password before signing in', function () {
    $this->actingAs($this->admin)->post(route('admin.properties.store'), $this->payload)->assertRedirect();
    $owner = User::query()->where('email', 'aina@villa.test')->sole();
    expect(app(PropertyOwners::class)->isOwner(Property::query()->sole(), $owner))->toBeTrue()
        ->and($owner->hasVerifiedEmail())->toBeFalse()
        ->and($owner->initial_password_expires_at->timestamp)->toBe(now()->addHours(72)->timestamp)
        ->and(Hash::check($this->payload['password'], $owner->password))->toBeTrue()
        ->and(StaffInvitation::query()->count())->toBe(0);
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $owner->email, 'password' => $this->payload['password']])->assertRedirect(route('login.otp.show'));
    $this->assertGuest();
    $this->get(route('login.otp.show'))->assertInertia(fn (Assert $page) => $page->where('initialPassword', true));
    $code = Notification::sent($owner, NewDeviceCodeNotification::class)->sole()->code;
    $this->post(route('login.otp.store'), ['code' => $code])->assertSessionHasErrors('password');
    $this->post(route('login.otp.store'), ['code' => $code === '000000' ? '111111' : '000000', 'password' => 'Personal-password-234', 'password_confirmation' => 'Personal-password-234'])->assertSessionHasErrors('code');
    expect($owner->refresh()->hasVerifiedEmail())->toBeFalse();
    $this->post(route('login.otp.store'), ['code' => $code, 'password' => 'New-Owner-123', 'password_confirmation' => 'New-Owner-123'])->assertSessionHasErrors('password');
    $this->assertGuest();
    $this->post(route('login.otp.store'), ['code' => $code, 'password' => 'Personal-password-234', 'password_confirmation' => 'Personal-password-234'])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($owner);
    expect($owner->refresh()->hasVerifiedEmail())->toBeTrue()
        ->and($owner->initial_password_expires_at)->toBeNull()
        ->and(Hash::check('Personal-password-234', $owner->password))->toBeTrue();
});

test('expired initial credentials require password recovery', function () {
    $this->actingAs($this->admin)->post(route('admin.properties.store'), $this->payload)->assertRedirect();
    $owner = User::query()->where('email', 'aina@villa.test')->sole();
    $this->post(route('logout'));
    $this->travel(73)->hours();
    $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'New-Owner-123'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->post(route('password.update'), ['email' => $owner->email, 'token' => Password::broker()->createToken($owner), 'password' => 'Recovered-1234', 'password_confirmation' => 'Recovered-1234'])->assertSessionHasNoErrors()->assertRedirect();
    expect($owner->refresh()->initial_password_expires_at)->toBeNull();
});

test('initial setup validates fields and never replaces an existing account', function () {
    $this->actingAs($this->admin)->post(route('admin.properties.store'), array_merge($this->payload, ['owner_name' => '', 'password_confirmation' => 'different']))->assertSessionHasErrors(['owner_name', 'password'])->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
    $existing = User::factory()->create(['email' => 'aina@villa.test']);
    $hash = $existing->password;
    $this->post(route('admin.properties.store'), $this->payload);
    expect(Property::query()->count())->toBe(0)->and($existing->refresh()->password)->toBe($hash);
});
