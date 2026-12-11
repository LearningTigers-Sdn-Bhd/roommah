<?php

declare(strict_types=1);

use App\Actions\BusinessDates\MakePropertyLive;
use App\Actions\Notifications\PruneNotifications;
use App\Actions\Staff\DeactivateStaff;
use App\Enums\Notifications\NotificationType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Notifications\PropertyDatabaseNotification;
use App\Models\User;
use App\Notifications\Notifications\PropertyWentLiveNotification;
use App\Services\Notifications\NotificationInbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('guests are redirected from inbox routes', function () {
    $id = (string) Str::uuid();

    $this->get(route('account.inbox.index'))->assertRedirect(route('login'));
    $this->post(route('account.inbox.read', $id))->assertRedirect(route('login'));
    $this->delete(route('account.inbox.unread', $id))->assertRedirect(route('login'));
    $this->post(route('account.inbox.read-all'))->assertRedirect(route('login'));
});

test('inbox lists only the users own notifications from active properties with pagination and tabs', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $otherProperty = PropertyTestHelper::createProperty(live: true);

    $user = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner, $user);
    $secondOwnerB = PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner);
    $otherUser = PropertyTestHelper::addStaff($otherProperty, DefaultRoleEnum::Owner);

    $user->notifyNow(new PropertyWentLiveNotification($propertyA), ['database']);
    $user->notifyNow(new PropertyWentLiveNotification($propertyB), ['database']);
    $otherUser->notifyNow(new PropertyWentLiveNotification($otherProperty), ['database']);

    // Deactivate user's membership at propertyB -> rows from propertyB disappear
    app(DeactivateStaff::class)($secondOwnerB, $propertyB, $user);

    $this->actingAs($user)
        ->get(route('account.inbox.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/inbox')
            ->where('tab', 'all')
            ->where('unreadCount', 1)
            ->has('notifications.data', 1)
            ->where('notifications.data.0.type', NotificationType::PropertyWentLive->value)
            ->where('notifications.data.0.propertyCode', $propertyA->code)
            ->where('notifications.data.0.url', "/p/{$propertyA->code}")
            ->where('notifications.data.0.read', false)
        );
});

test('mark read, mark unread and mark all read work and refuse other users or inaccessible properties with 404', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $user = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner, $user);
    $secondOwnerB = PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner);
    $otherUser = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);

    $user->notifyNow(new PropertyWentLiveNotification($propertyA), ['database']);
    $user->notifyNow(new PropertyWentLiveNotification($propertyA), ['database']);
    $user->notifyNow(new PropertyWentLiveNotification($propertyB), ['database']);
    $otherUser->notifyNow(new PropertyWentLiveNotification($propertyA), ['database']);

    app(DeactivateStaff::class)($secondOwnerB, $propertyB, $user);

    $ownRows = PropertyDatabaseNotification::query()
        ->where('notifiable_id', $user->id)
        ->where('property_id', $propertyA->id)
        ->get();
    $hiddenRow = PropertyDatabaseNotification::query()
        ->where('notifiable_id', $user->id)
        ->where('property_id', $propertyB->id)
        ->firstOrFail();
    $otherUserRow = PropertyDatabaseNotification::query()
        ->where('notifiable_id', $otherUser->id)
        ->firstOrFail();

    // Mark read
    $this->actingAs($user)
        ->post(route('account.inbox.read', $ownRows[0]->id))
        ->assertRedirect();
    expect($ownRows[0]->refresh()->read_at)->not->toBeNull();

    // Unread tab shows only the remaining unread row
    $this->actingAs($user)
        ->get(route('account.inbox.index', ['tab' => 'unread']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'unread')
            ->where('unreadCount', 1)
            ->has('notifications.data', 1)
            ->where('notifications.data.0.id', $ownRows[1]->id)
        );

    // Mark unread
    $this->actingAs($user)
        ->delete(route('account.inbox.unread', $ownRows[0]->id))
        ->assertRedirect();
    expect($ownRows[0]->refresh()->read_at)->toBeNull();

    // Mark all read only affects visible rows
    $this->actingAs($user)
        ->post(route('account.inbox.read-all'))
        ->assertRedirect();
    expect($ownRows[0]->refresh()->read_at)->not->toBeNull()
        ->and($ownRows[1]->refresh()->read_at)->not->toBeNull()
        ->and($hiddenRow->refresh()->read_at)->toBeNull()
        ->and($otherUserRow->refresh()->read_at)->toBeNull();

    // Foreign user's row or deactivated property's row returns 404
    $this->actingAs($user)->post(route('account.inbox.read', $otherUserRow->id))->assertNotFound();
    $this->actingAs($user)->delete(route('account.inbox.unread', $otherUserRow->id))->assertNotFound();
    $this->actingAs($user)->post(route('account.inbox.read', $hiddenRow->id))->assertNotFound();
    $this->actingAs($user)->delete(route('account.inbox.unread', $hiddenRow->id))->assertNotFound();
});

test('bad notification ids answer 404 and bad filters answer 422', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $user = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $this->actingAs($user)->post('/account/inbox/not-a-uuid/read')->assertNotFound();
    $this->actingAs($user)->delete('/account/inbox/12345/read')->assertNotFound();
    $this->actingAs($user)->post('/account/inbox/'.Str::uuid().'/read')->assertNotFound();

    $this->actingAs($user)
        ->getJson('/account/inbox?tab[]=all')
        ->assertJsonValidationErrors('tab');

    $this->actingAs($user)
        ->getJson('/account/inbox?tab=unknown')
        ->assertJsonValidationErrors('tab');

    $this->actingAs($user)
        ->getJson('/account/inbox?page[]=1')
        ->assertJsonValidationErrors('page');
});

test('staff pages share unreadNotificationsCount and unreadCount runs one query', function () {
    $property = PropertyTestHelper::createProperty(live: false);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $admin = User::factory()->admin()->create();

    app(MakePropertyLive::class)($admin, $property);

    $inbox = app(NotificationInbox::class);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $count = $inbox->unreadCount($owner);
    $unreadQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($count)->toBe(1)
        ->and($unreadQueries)->toBe(1);

    $this->actingAs($owner)
        ->get(route('property.dashboard', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('unreadNotificationsCount', 1)
        );
});

test('inbox listing runs a constant number of queries regardless of notification count', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $user = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner, $user);

    for ($i = 0; $i < 15; $i++) {
        $user->notifyNow(new PropertyWentLiveNotification($i % 2 === 0 ? $propertyA : $propertyB), ['database']);
    }

    $this->actingAs($user);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('account.inbox.index'))->assertOk();
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Auth/session + shared Inertia props + inbox pagination (count, page, eager properties, unread count)
    expect($queryCount)->toBeLessThanOrEqual(10);
});

test('prune command deletes notifications older than one year and keeps newer ones', function () {
    $this->travelTo(now()->startOfSecond());

    $property = PropertyTestHelper::createProperty(live: true);
    $user = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $user->notifyNow(new PropertyWentLiveNotification($property), ['database']);
    $user->notifyNow(new PropertyWentLiveNotification($property), ['database']);

    $rows = PropertyDatabaseNotification::query()->orderBy('id')->get();
    DB::table('notifications')
        ->where('id', $rows[0]->id)
        ->update(['created_at' => now()->subDays(PruneNotifications::RETENTION_DAYS + 1)]);
    DB::table('notifications')
        ->where('id', $rows[1]->id)
        ->update(['created_at' => now()->subDays(PruneNotifications::RETENTION_DAYS - 1)]);

    $this->artisan('notifications:prune')->assertSuccessful();

    expect(PropertyDatabaseNotification::query()->pluck('id')->all())->toBe([$rows[1]->id]);

    // Running again deletes nothing more
    expect(app(PruneNotifications::class)())->toBe(0);
});
