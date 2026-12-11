<?php

declare(strict_types=1);

use App\Actions\BusinessDates\MakePropertyLive;
use App\Actions\Staff\AcceptStaffInvitation;
use App\Actions\Staff\DeactivateStaff;
use App\Enums\Notifications\NotificationType;
use App\Enums\Property\PropertyStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Events\BusinessDates\PropertyWentLive;
use App\Models\Notifications\PropertyDatabaseNotification;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Notifications\PropertyWentLiveNotification;
use App\Notifications\Notifications\StaffJoinedNotification;
use App\Notifications\Staff\StaffInvitationNotification;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\PropertyTestHelper;

test('accepting an invitation notifies staff with staff.manage in-app and by email, excluding the joiner and ineligible users', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $otherProperty = PropertyTestHelper::createProperty(live: true);

    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $deactivatedMember = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    app(DeactivateStaff::class)($owner, $property, $deactivatedMember);

    $deactivatedUser = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $deactivatedUser->forceFill(['deactivated_at' => now()])->save();

    $otherPropertyOwner = PropertyTestHelper::addStaff($otherProperty, DefaultRoleEnum::Owner);
    $adminWithoutMembership = User::factory()->admin()->create();

    $managerRole = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::Manager)
        ->firstOrFail();

    $token = 'test-invitation-token-'.str_repeat('a', 32);
    $property->staffInvitations()->create([
        'email' => 'new.manager@example.test',
        'role_id' => $managerRole->id,
        'invited_by' => $owner->id,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addHours(StaffInvitation::VALID_HOURS),
        'last_sent_at' => now(),
    ]);

    Notification::fake();

    $joined = app(AcceptStaffInvitation::class)($token, 'New Manager', 'StrongPass123!');

    Notification::assertSentTo($owner, StaffJoinedNotification::class, function (StaffJoinedNotification $notification, array $channels): bool {
        return $channels === ['database', 'mail'];
    });
    Notification::assertSentTo($manager, StaffJoinedNotification::class);
    Notification::assertNotSentTo($joined, StaffJoinedNotification::class);
    Notification::assertNotSentTo($frontDesk, StaffJoinedNotification::class);
    Notification::assertNotSentTo($deactivatedMember, StaffJoinedNotification::class);
    Notification::assertNotSentTo($deactivatedUser, StaffJoinedNotification::class);
    Notification::assertNotSentTo($otherPropertyOwner, StaffJoinedNotification::class);
    Notification::assertNotSentTo($adminWithoutMembership, StaffJoinedNotification::class);
});

test('making a property live notifies active owners only', function () {
    $property = PropertyTestHelper::createProperty(live: false);
    $otherProperty = PropertyTestHelper::createProperty(live: true);

    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $deactivatedOwner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(DeactivateStaff::class)($owner, $property, $deactivatedOwner);
    $otherOwner = PropertyTestHelper::addStaff($otherProperty, DefaultRoleEnum::Owner);
    $admin = User::factory()->admin()->create();

    Notification::fake();

    app(MakePropertyLive::class)($admin, $property);

    Notification::assertSentTo($owner, PropertyWentLiveNotification::class, function (PropertyWentLiveNotification $notification, array $channels): bool {
        return $channels === ['database', 'mail'];
    });
    Notification::assertNotSentTo($manager, PropertyWentLiveNotification::class);
    Notification::assertNotSentTo($deactivatedOwner, PropertyWentLiveNotification::class);
    Notification::assertNotSentTo($otherOwner, PropertyWentLiveNotification::class);
    Notification::assertNotSentTo($admin, PropertyWentLiveNotification::class);
});

test('database notifications store real property_id, enum type and path-only url with no host or class name', function () {
    $property = PropertyTestHelper::createProperty(live: false);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $admin = User::factory()->admin()->create();

    app(MakePropertyLive::class)($admin, $property);

    $row = PropertyDatabaseNotification::query()->where('notifiable_id', $owner->id)->first();

    expect($row)->not->toBeNull()
        ->and($row->property_id)->toBe($property->id)
        ->and($row->type)->toBe(NotificationType::PropertyWentLive->value)
        ->and($row->notifiable_type)->toBe('user')
        ->and($row->data)->not->toHaveKey('property_code')
        ->and($row->data['url'])->toBe("/p/{$property->code}")
        ->and(str_contains($row->data['url'], '://'))->toBeFalse();
});

test('queued notification re-checks membership, account status and permission without a team and restores previous team', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $otherProperty = PropertyTestHelper::createProperty(live: true);

    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $joiner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();

    $notification = new StaffJoinedNotification($property, $joiner, $role);

    expect($notification->tries)->toBe(3)
        ->and($notification->timeout)->toBe(30)
        ->and($notification->backoff())->toBe([10, 60, 300])
        ->and($notification->afterCommit)->toBeTrue();

    // No permission team set (as in a queue worker)
    setPermissionsTeamId(null);
    expect($notification->shouldSend($manager, 'database'))->toBeTrue()
        ->and(getPermissionsTeamId())->toBeNull();

    // Preserves and restores a pre-existing team id
    setPermissionsTeamId($otherProperty->id);
    expect($notification->shouldSend($manager, 'mail'))->toBeTrue()
        ->and(getPermissionsTeamId())->toBe($otherProperty->id);
    setPermissionsTeamId(null);

    // Revoking permission after queuing stops delivery
    $frontDeskRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();
    setPermissionsTeamId($property->id);
    $manager->syncRoles($frontDeskRole);
    setPermissionsTeamId(null);

    expect($notification->shouldSend($manager, 'mail'))->toBeFalse();

    // Deactivating account after queuing stops delivery even for mandatory PropertyWentLive
    $wentLive = new PropertyWentLiveNotification($property);
    expect($wentLive->shouldSend($owner, 'mail'))->toBeTrue();

    $owner->forceFill(['deactivated_at' => now()])->save();
    expect($wentLive->shouldSend($owner, 'mail'))->toBeFalse();

    // Deactivating membership after queuing stops delivery
    $owner->forceFill(['deactivated_at' => null])->save();
    $secondOwner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(DeactivateStaff::class)($secondOwner, $property, $owner);
    expect($wentLive->shouldSend($owner, 'database'))->toBeFalse();

    // A deactivated membership stops delivery even when the role is still assigned
    expect($wentLive->shouldSend($secondOwner, 'database'))->toBeTrue();
    $secondOwner->memberships()->update(['deactivated_at' => now()]);
    expect($wentLive->shouldSend($secondOwner, 'database'))->toBeFalse();
});

test('a queue or mail outage reports the error without breaking the triggering action', function () {
    $property = PropertyTestHelper::createProperty(live: false);
    PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $admin = User::factory()->admin()->create();

    $reported = [];
    $handler = app(ExceptionHandler::class);
    $originalHandler = $handler;
    app()->instance(ExceptionHandler::class, new class($originalHandler, $reported) implements ExceptionHandler
    {
        /** @param array<int, Throwable> $reported */
        public function __construct(
            private readonly ExceptionHandler $inner,
            public array &$reported,
        ) {}

        public function report(Throwable $e): void
        {
            $this->reported[] = $e;
        }

        public function shouldReport(Throwable $e): bool
        {
            return true;
        }

        public function render($request, Throwable $e)
        {
            return $this->inner->render($request, $e);
        }

        public function renderForConsole($output, Throwable $e): void
        {
            $this->inner->renderForConsole($output, $e);
        }
    });

    Queue::shouldReceive('connection')->andThrow(new RuntimeException('Queue server down'));

    $live = app(MakePropertyLive::class)($admin, $property);

    expect($live->status)->toBe(PropertyStatus::Live)
        ->and($reported)->toHaveCount(1)
        ->and($reported[0]->getMessage())->toBe('Queue server down');
});

test('finding recipients runs a single query regardless of staff count', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    for ($i = 0; $i < 5; $i++) {
        PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
        PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    }

    $recipients = app(NotificationRecipients::class);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $manageStaff = $recipients->forPermission($property, PermissionEnum::StaffManage);
    $permissionQueries = count(DB::getQueryLog());

    DB::flushQueryLog();
    $owners = $recipients->owners($property);
    $ownerQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($manageStaff)->toHaveCount(6)
        ->and($owners)->toHaveCount(1)
        ->and($permissionQueries)->toBe(1)
        ->and($ownerQueries)->toBe(1);
});

test('staff-written names cannot inject html or markdown links into emails', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $property->forceFill(['name' => 'Hotel <b>Bold</b> [phish](https://evil.test)'])->save();

    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $joiner = User::factory()->create(['name' => '<script>alert(1)</script> [click](https://evil.test)']);
    $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Manager)->firstOrFail();
    $role->forceFill(['name' => 'Boss <a href="https://evil.test">x</a> [trap](https://evil.test)'])->save();

    $invitation = $property->staffInvitations()->create([
        'email' => 'invitee@example.test',
        'role_id' => $role->id,
        'invited_by' => $owner->id,
        'token_hash' => hash('sha256', 'invite-token-123'),
        'expires_at' => now()->addHours(StaffInvitation::VALID_HOURS),
        'last_sent_at' => now(),
    ])->load(['property', 'role']);

    $renderHtml = static fn (MailMessage $message): string => (string) $message->render();

    $staffJoinedHtml = $renderHtml((new StaffJoinedNotification($property, $joiner, $role))->toMail($owner));
    $wentLiveHtml = $renderHtml((new PropertyWentLiveNotification($property))->toMail($owner));
    $invitationHtml = $renderHtml((new StaffInvitationNotification($invitation, 'invite-token-123'))->toMail($owner));

    foreach ([$staffJoinedHtml, $wentLiveHtml, $invitationHtml] as $html) {
        expect($html)->not->toContain('<script>')
            ->and($html)->not->toContain('<b>Bold</b>')
            ->and($html)->not->toContain('<a href="https://evil.test"')
            ->and($html)->toContain('[phish](https://evil.test)');
    }
});

test('staff joined and property went live emails render without errors when sent', function () {
    Mail::fake();
    $property = PropertyTestHelper::createProperty(live: false);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $admin = User::factory()->admin()->create();

    app(MakePropertyLive::class)($admin, $property);

    expect($owner->notifications()->count())->toBe(1);
});

test('queueing a notification runs the same number of queries for one recipient or many', function () {
    $countQueries = function (int $owners): int {
        $property = PropertyTestHelper::createProperty(live: true);

        for ($i = 0; $i < $owners; $i++) {
            PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
        }

        Queue::fake();
        DB::flushQueryLog();
        DB::enableQueryLog();
        PropertyWentLive::dispatch($property);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        Queue::assertPushedTimes(SendQueuedNotifications::class, $owners * 2);

        return $queries;
    };

    expect($countQueries(5))->toBe($countQueries(1));
});
