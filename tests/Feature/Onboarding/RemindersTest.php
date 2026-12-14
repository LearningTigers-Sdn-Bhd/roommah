<?php

declare(strict_types=1);

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Onboarding\OnboardingReminder;
use App\Notifications\Staff\StaffInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Tests\Support\PropertyTestHelper;

test('each idle stage queues one owner reminder and successful settings writes restart the clock', function (): void {
    Notification::fake();
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);

    $this->travel(23)->hours();
    $this->artisan('onboarding:send-reminders')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travel(1)->hour();
    $this->artisan('onboarding:send-reminders')->assertSuccessful();
    $this->artisan('onboarding:send-reminders')->assertSuccessful();
    Notification::assertSentToTimes($owner, OnboardingReminder::class, 1);
    Notification::assertNotSentTo($manager, OnboardingReminder::class);
    Notification::assertSentTo($owner, OnboardingReminder::class, fn (OnboardingReminder $notice): bool => $notice->path === route(
        'property.onboarding.show', ['property' => $property, 'step' => 'basics'], absolute: false,
    ));
    expect($property->refresh()->onboarding_reminder_stage)->toBe(1);
    $queued = Notification::sent($owner, OnboardingReminder::class)->sole();
    expect($queued->shouldSend($owner, 'mail'))->toBeTrue();

    $profile = route('property.settings.profile.update', $property);
    $this->actingAs($owner)->from(route('property.settings.profile', $property))
        ->put($profile, [])->assertSessionHasErrors('name');
    expect($property->refresh()->onboarding_last_activity_at)->toBeNull();

    $this->put($profile, ['name' => 'Bay Hotel', 'address_line1' => '12 Beach Road'])->assertRedirect();
    expect($property->refresh()->onboarding_reminder_stage)->toBe(0)
        ->and($property->onboarding_last_activity_at?->equalTo(now()))->toBeTrue();

    expect($queued->shouldSend($owner, 'mail'))->toBeFalse();

    $this->travel(72)->hours();
    $this->artisan('onboarding:send-reminders')->assertSuccessful();
    $this->artisan('onboarding:send-reminders')->assertSuccessful();
    expect($property->refresh()->onboarding_reminder_stage)->toBe(2);
    Notification::assertSentToTimes($owner, OnboardingReminder::class, 2);
});

test('reminders honor owner preferences and property lifecycle', function (): void {
    Notification::fake();
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    foreach (NotificationChannel::cases() as $channel) {
        $owner->notificationPreferences()->create(['type' => NotificationType::OnboardingReminder, 'channel' => $channel, 'enabled' => false]);
    }

    Property::factory()->suspended()->create(['onboarding_started_at' => now()->subDays(4)]);
    Property::factory()->live()->create(['onboarding_started_at' => now()->subDays(4)]);
    $this->travel(72)->hours();
    $this->artisan('onboarding:send-reminders')->assertSuccessful();

    Notification::assertNothingSent();
    expect($property->refresh()->onboarding_reminder_stage)->toBe(0);
});

test('a pending owner receives a refreshed setup invitation through the existing action', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = PropertyTestHelper::createProperty();
    $this->actingAs($admin)->post(route('admin.properties.owner.invite', $property), ['owner_email' => 'owner@hotel.test'])
        ->assertRedirect();
    $original = $property->staffInvitations()->sole();

    $this->travel(72)->hours();
    $this->artisan('onboarding:send-reminders')->assertSuccessful();
    $this->artisan('onboarding:send-reminders')->assertSuccessful();

    Notification::assertSentOnDemandTimes(StaffInvitationNotification::class, 2);
    $refreshed = $property->staffInvitations()->open()->sole();
    expect($original->refresh()->isUsable())->toBeFalse()
        ->and($refreshed)->toBeInstanceOf(StaffInvitation::class)
        ->and($refreshed->isUsable())->toBeTrue()
        ->and($refreshed->email)->toBe($original->email)
        ->and($property->refresh()->onboarding_reminder_stage)->toBe(2);
});
