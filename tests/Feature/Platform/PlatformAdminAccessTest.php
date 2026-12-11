<?php

declare(strict_types=1);

use App\Actions\Platform\RemovePlatformAdmin;
use App\Exceptions\ActionRefused;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Support\PropertyTestHelper;

test('non-admins receive 404 on admin routes and guests are redirected to login', function () {
    $staff = User::factory()->create();

    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

    $this->actingAs($staff)->get(route('admin.dashboard'))->assertNotFound();
    $this->actingAs($staff)->get(route('admin.admins.index'))->assertNotFound();
    $this->actingAs($staff)->post(route('admin.admins.store'), [
        'name' => 'Nope',
        'email' => 'nope@example.com',
    ])->assertNotFound();
    $this->actingAs($staff)->get(route('admin.settings.edit'))->assertNotFound();
    $this->actingAs($staff)->put(route('admin.settings.update'), [
        'require_go_live_approval' => true,
    ])->assertNotFound();
});

test('is_admin is never mass assignable and the profile and invitation forms cannot set it', function () {
    expect(fn (): User => User::query()->create([
        'name' => 'Attacker',
        'email' => 'attacker@example.com',
        'password' => 'password',
        'is_admin' => true,
    ]))->toThrow(MassAssignmentException::class);

    $user = User::factory()->create();
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Staff',
        'email' => $user->email,
        'is_admin' => true,
    ])->assertSessionHasNoErrors();
    expect($user->refresh()->is_admin)->toBeFalse();
    auth()->logout();

    $property = PropertyTestHelper::createProperty();
    $invitation = StaffInvitation::factory()->create([
        'property_id' => $property->id,
        'role_id' => $property->roles()->value('id'),
        'token_hash' => hash('sha256', 'invited'),
    ]);
    $this->post(route('invitations.accept', ['token' => 'invited']), [
        'name' => 'Invited',
        'password' => 'StrongPass#12345',
        'password_confirmation' => 'StrongPass#12345',
        'is_admin' => true,
    ])->assertRedirect(route('dashboard'));
    expect(User::query()->where('email', $invitation->email)->sole()->is_admin)->toBeFalse();
});

test('console command creates a platform admin and emails a password reset link without printing a password', function () {
    Notification::fake();

    $this->artisan('platform:create-admin', [
        'email' => 'Founder@Example.com',
        '--name' => 'Founder Admin',
    ])
        ->expectsOutputToContain('founder@example.com')
        ->doesntExpectOutputToContain('password:')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'founder@example.com')->sole();

    expect($admin->is_admin)->toBeTrue()
        ->and($admin->name)->toBe('Founder Admin')
        ->and($admin->email_verified_at)->not->toBeNull();

    Notification::assertSentTo($admin, ResetPassword::class);

    // Running again with the same email is refused.
    $this->artisan('platform:create-admin', [
        'email' => 'founder@example.com',
    ])->assertFailed();
});

test('admin with two-factor can list, invite, and remove another admin, but cannot remove self or the last admin', function () {
    Notification::fake();

    $admin = User::factory()->admin()->withTwoFactor()->create(['name' => 'First Admin']);

    $this->actingAs($admin)
        ->get(route('admin.admins.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/admins/index')
            ->has('admins', 1),
        );

    // Invite second admin.
    $this->actingAs($admin)
        ->post(route('admin.admins.store'), [
            'name' => 'Second Admin',
            'email' => 'second@example.com',
        ])
        ->assertRedirect(route('admin.admins.index'));

    $second = User::query()->where('email', 'second@example.com')->sole();
    expect($second->is_admin)->toBeTrue();
    Notification::assertSentTo($second, ResetPassword::class);

    // Cannot remove self.
    $this->actingAs($admin)
        ->from(route('admin.admins.index'))
        ->delete(route('admin.admins.destroy', $admin))
        ->assertRedirect(route('admin.admins.index'))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($admin->fresh()->is_admin)->toBeTrue();

    // Can remove second admin.
    $this->actingAs($admin)
        ->delete(route('admin.admins.destroy', $second))
        ->assertRedirect(route('admin.admins.index'));

    expect($second->fresh()->is_admin)->toBeFalse()
        ->and($second->fresh()->isDeactivated())->toBeTrue();

    // Cannot remove the last remaining active admin (verified directly on Action).
    $otherNonAdmin = User::factory()->create();
    expect(fn () => app(RemovePlatformAdmin::class)($otherNonAdmin, $admin))
        ->toThrow(ActionRefused::class);

    expect($admin->fresh()->is_admin)->toBeTrue();
});
