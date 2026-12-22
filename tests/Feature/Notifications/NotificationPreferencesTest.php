<?php

declare(strict_types=1);

use App\Actions\Notifications\UpdatePropertyNotificationSetting;
use App\Actions\Notifications\UpdateUserNotificationPreference;
use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Notifications\PropertyNotificationSetting;
use App\Models\Notifications\UserNotificationPreference;
use App\Models\Platform\Activity;
use App\Models\Staff\Role;
use App\Models\User;
use App\Notifications\Notifications\PropertyWentLiveNotification;
use App\Notifications\Notifications\StaffJoinedNotification;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('property notification settings enforce settings.manage and property scope', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $otherProperty = PropertyTestHelper::createProperty(live: true);

    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $otherOwner = PropertyTestHelper::addStaff($otherProperty, DefaultRoleEnum::Owner);

    $indexUrl = route('property.settings.notifications.index', $property);
    $updateUrl = route('property.settings.notifications.update', [
        'property' => $property->code,
        'type' => NotificationType::StaffJoined->value,
        'channel' => NotificationChannel::Mail->value,
    ]);

    // No permission -> 403
    $this->actingAs($frontDesk)->get($indexUrl)->assertForbidden();
    $this->actingAs($frontDesk)->put($updateUrl, ['enabled' => false])->assertForbidden();

    // Another property -> 404
    $this->actingAs($otherOwner)->get($indexUrl)->assertNotFound();
    $this->actingAs($otherOwner)->put($updateUrl, ['enabled' => false])->assertNotFound();

    // Allowed staff -> 200
    $this->actingAs($owner)
        ->get($indexUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('property/settings/notifications')
            ->has('rows', count(NotificationType::cases()))
        );
});

test('property switch stores sparse rows and records activity with property_id', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $url = route('property.settings.notifications.update', [
        'property' => $property->code,
        'type' => NotificationType::StaffJoined->value,
        'channel' => NotificationChannel::Mail->value,
    ]);

    // Turn off -> sparse row created + activity logged with property_id
    $this->actingAs($owner)
        ->put($url, ['enabled' => false])
        ->assertRedirect();

    expect(PropertyNotificationSetting::query()->where('property_id', $property->id)->count())->toBe(1);

    $activity = Activity::query()
        ->where('event', 'notifications.setting-updated')
        ->where('property_id', $property->id)
        ->latest('id')
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity->causer_id)->toBe($owner->id)
        ->and($activity->properties->get('type'))->toBe(NotificationType::StaffJoined->value)
        ->and($activity->properties->get('channel'))->toBe(NotificationChannel::Mail->value)
        ->and($activity->properties->get('enabled'))->toBeFalse();

    // Turn back on (matches default) -> sparse row removed + activity logged
    $this->actingAs($owner)
        ->put($url, ['enabled' => true])
        ->assertRedirect();

    expect(PropertyNotificationSetting::query()->where('property_id', $property->id)->count())->toBe(0)
        ->and(Activity::query()->where('event', 'notifications.setting-updated')->where('property_id', $property->id)->count())->toBe(2);
});

test('property and user endpoints refuse unknown types, wrong channels, mandatory types and bad input', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    // Property switch refusals
    $this->actingAs($owner)
        ->putJson("/p/{$property->code}/settings/notifications/unknown_type/mail", ['enabled' => false])
        ->assertJsonValidationErrors('type');

    $this->actingAs($owner)
        ->putJson("/p/{$property->code}/settings/notifications/staff_joined/sms", ['enabled' => false])
        ->assertJsonValidationErrors('channel');

    $this->actingAs($owner)
        ->putJson("/p/{$property->code}/settings/notifications/staff_joined/mail", ['enabled' => ['nope']])
        ->assertJsonValidationErrors('enabled');

    $this->actingAs($owner)
        ->putJson("/p/{$property->code}/settings/notifications/property_went_live/mail", ['enabled' => false])
        ->assertStatus(422);

    // User choice refusals
    $this->actingAs($owner)
        ->putJson('/account/notifications/unknown_type/mail', ['enabled' => false])
        ->assertJsonValidationErrors('type');

    $this->actingAs($owner)
        ->putJson('/account/notifications/staff_joined/sms', ['enabled' => false])
        ->assertJsonValidationErrors('channel');

    $this->actingAs($owner)
        ->putJson('/account/notifications/property_went_live/database', ['enabled' => false])
        ->assertStatus(422);
});

test('user account notification page shows only types the user can receive at active properties', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $admin = User::factory()->admin()->create();

    $this->get(route('account.notifications.edit'))->assertRedirect(route('login'));

    $this->actingAs($owner)
        ->get(route('account.notifications.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/notifications')
            ->where('rows', fn ($rows): bool => $rows->contains('type', NotificationType::AiChatEscalated->value)
                && $rows->contains('type', NotificationType::GoLiveRejected->value)
                && $rows->contains('type', NotificationType::OnboardingReminder->value)
                && $rows->contains('type', NotificationType::SupportMoneyCorrection->value))
        );

    $this->actingAs($manager)
        ->get(route('account.notifications.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows', fn ($rows): bool => $rows->contains('type', NotificationType::AiChatEscalated->value))
            ->where('rows.0.type', NotificationType::StaffJoined->value)
        );

    $this->actingAs($frontDesk)
        ->get(route('account.notifications.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows', fn ($rows): bool => $rows->contains('type', NotificationType::AiChatEscalated->value)
                && ! $rows->contains('type', NotificationType::StaffJoined->value)));

    $this->actingAs($housekeeping)
        ->get(route('account.notifications.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows', 2)
            ->where('rows.0.type', NotificationType::GuestRequestReceived->value)
            ->where('rows.1.type', NotificationType::RoomAssigned->value));

    $this->actingAs($admin)
        ->get(route('account.notifications.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 0));
});

test('a user cannot turn on what the property turned off and preferences control delivery', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $joiner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();

    // Property turns off StaffJoined mail
    app(UpdatePropertyNotificationSetting::class)(
        $owner,
        $property,
        NotificationType::StaffJoined,
        NotificationChannel::Mail,
        false,
    );

    // User cannot turn StaffJoined mail back on
    $this->actingAs($manager)
        ->putJson(route('account.notifications.update', [
            'type' => NotificationType::StaffJoined->value,
            'channel' => NotificationChannel::Mail->value,
        ]), ['enabled' => true])
        ->assertStatus(422);

    // FrontDesk cannot update StaffJoined at all (not receivable)
    $this->actingAs($frontDesk)
        ->putJson(route('account.notifications.update', [
            'type' => NotificationType::StaffJoined->value,
            'channel' => NotificationChannel::Database->value,
        ]), ['enabled' => false])
        ->assertStatus(422);

    // Manager can turn off StaffJoined database (property has it enabled)
    $this->actingAs($manager)
        ->put(route('account.notifications.update', [
            'type' => NotificationType::StaffJoined->value,
            'channel' => NotificationChannel::Database->value,
        ]), ['enabled' => false])
        ->assertRedirect();

    expect(UserNotificationPreference::query()->where('user_id', $manager->id)->count())->toBe(1);

    // Resolution order:
    // - Owner: mail OFF (property switch), database ON
    // - Manager: mail OFF (property switch), database OFF (user choice)
    // - PropertyWentLive: mandatory -> both ON for owner
    $preferences = app(NotificationPreferences::class);
    expect($preferences->channelsFor($owner, NotificationType::StaffJoined, $property))->toBe(['database'])
        ->and($preferences->channelsFor($manager, NotificationType::StaffJoined, $property))->toBe([])
        ->and($preferences->channelsFor($owner, NotificationType::PropertyWentLive, $property))->toBe(['database', 'mail']);

    // Queued notification re-check respects preferences
    $staffJoined = new StaffJoinedNotification($property, $joiner, $role);
    $wentLive = new PropertyWentLiveNotification($property);

    expect($staffJoined->shouldSend($owner, 'mail'))->toBeFalse()
        ->and($staffJoined->shouldSend($owner, 'database'))->toBeTrue()
        ->and($staffJoined->shouldSend($manager, 'database'))->toBeFalse()
        ->and($wentLive->shouldSend($owner, 'mail'))->toBeTrue();

    // Turning user preference back to default deletes sparse row
    app(UpdateUserNotificationPreference::class)(
        $manager,
        NotificationType::StaffJoined,
        NotificationChannel::Database,
        true,
    );
    expect(UserNotificationPreference::query()->where('user_id', $manager->id)->count())->toBe(0);
});

test('the account notification page runs the same number of queries for one property or many', function () {
    $countQueries = function (int $properties): int {
        $user = User::factory()->create();

        for ($i = 0; $i < $properties; $i++) {
            PropertyTestHelper::addStaff(PropertyTestHelper::createProperty(live: true), DefaultRoleEnum::Owner, $user);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = app(NotificationPreferences::class)->userMatrix($user->fresh());
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($rows)->toHaveCount(count(NotificationType::cases()));

        return $queries;
    };

    expect($countQueries(5))->toBe($countQueries(1));
});
