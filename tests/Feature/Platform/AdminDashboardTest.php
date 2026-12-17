<?php

declare(strict_types=1);

use App\Enums\Property\PropertyStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Guests\Guest;
use App\Models\Platform\Partner;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('dashboard shows property status and Malaysia calendar growth with recent events', function (): void {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create();
    $live = Property::factory()->live()->create([
        'created_at' => '2026-09-30 15:59:00',
        'went_live_at' => '2026-09-30 16:01:00',
    ]);
    Property::factory()->create(['created_at' => '2026-09-30 16:00:00']);
    Property::factory()->suspended()->create(['created_at' => '2026-01-01 00:00:00']);
    $url = route('admin.dashboard');

    $this->actingAs($staff)->get($url)->assertNotFound();
    $this->actingAs($admin)->get($url)->assertInertia(fn (Assert $page) => $page->component('admin/dashboard')
        ->loadDeferredProps(fn (Assert $data) => $data
            ->where('summary.propertyCount', 3)
            ->where('summary.statuses.0.status', 'onboarding')->where('summary.statuses.0.count', 1)
            ->has('summary.growth', 6)->where('summary.growth.4.month', '2026-09')->where('summary.growth.4.signUps', 1)
            ->where('summary.growth.5.month', '2026-10')->where('summary.growth.5.signUps', 1)->where('summary.growth.5.goLives', 1)
            ->where('summary.recent.0.property.code', $live->code)->where('summary.recent.0.change', 'went_live')));
});

test('dashboard exposes actionable pending, stale setup, quiet property and overdue audit counts', function (): void {
    $admin = User::factory()->admin()->create();
    $pending = Property::factory()->create(['status' => PropertyStatus::PendingApproval]);
    Property::factory()->create(['onboarding_started_at' => now()->subDays(15)]);
    Property::factory()->create(['onboarding_started_at' => now()->subDays(20), 'onboarding_last_activity_at' => now()->subDay()]);
    $overdue = PropertyTestHelper::createProperty(live: true);
    $overdue->forceFill(['went_live_at' => now()->subDays(16)])->save();
    BusinessDate::factory()->for($overdue)->create(['date' => now()->subDays(2)->toDateString(), 'opened_at' => now()->subDays(2)]);
    $active = PropertyTestHelper::createProperty(live: true);
    $active->forceFill(['went_live_at' => now()->subDays(16)])->save();
    Reservation::factory()->for($active)->create();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $data) => $data
            ->has('todo', 4)
            ->where('todo.0.key', 'audit-overdue')->where('todo.0.propertyCode', $overdue->code)
            ->where('todo.0.propertyName', $overdue->name)->where('todo.0.daysBehind', 2)
            ->where('todo.1.key', 'approval')->where('todo.1.count', 1)
            ->where('todo.1.url', route('admin.properties.index', ['status' => $pending->status], absolute: false))
            ->where('todo.2.key', 'onboarding-idle')->where('todo.2.count', 1)
            ->where('todo.3.key', 'bookings-quiet')->where('todo.3.propertyCode', $overdue->code)));
});

test('overdue audits use local calendar days and put the oldest first', function (): void {
    $this->travelTo(now()->utc()->setTime(16, 5));
    foreach ([['UTC', 1], ['Asia/Kuala_Lumpur', 1], ['Asia/Kuala_Lumpur', 8]] as [$zone, $age]) {
        $property = PropertyTestHelper::createProperty(live: true);
        $property->settings()->update(['time_zone' => $zone]);
        BusinessDate::factory()->for($property)->create(['date' => now()->utc()->subDays($age)->toDateString()]);
    }
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps('default', fn (Assert $data) => $data
            ->has('todo', 2)->where('todo.0.daysBehind', 9)->where('todo.1.daysBehind', 2)));
});

test('admin search returns bounded property hits and exact booking references without guest details', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $staff = User::factory()->create();
    $property = Property::factory()->create(['name' => 'Kota 100%_ Lodge', 'city' => 'Kota Kinabalu']);
    Property::factory()->count(12)->create(['city' => 'Kota Kinabalu']);
    $guest = Guest::factory()->for($property)->create(['full_name' => 'Private Guest']);
    $booking = Reservation::factory()->for($property)->create(['booker_guest_id' => $guest->id]);

    $query = static fn (string $term): string => route('admin.search', ['q' => $term]);
    $this->actingAs($staff)->getJson($query($property->code))->assertNotFound();
    $this->actingAs(User::factory()->admin()->create())->getJson($query($property->code))->assertForbidden();
    $this->actingAs($admin)->getJson($query('Kota Kinabalu'))->assertJsonCount(10, 'hits');
    $this->getJson($query('%_'))->assertJsonCount(1, 'hits')->assertJsonPath('hits.0.propertyCode', $property->code);
    $this->getJson($query($booking->reference))->assertJsonCount(1, 'hits')
        ->assertJsonPath('hits.0.kind', 'reservation')->assertJsonPath('hits.0.label', $booking->reference)
        ->assertJsonPath('hits.0.url', route('admin.properties.show', ['property' => $property->code, 'manage' => 'support'], absolute: false))->assertDontSee('Private Guest');
    $this->getJson($query('Private Guest'))->assertJsonCount(0, 'hits');
    $this->getJson($query('X'))->assertJsonValidationErrors('q');
});

test('platform record search denies direct requests outside verified admin access', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $booking = Reservation::factory()->for($property)->create();
    $url = route('admin.search', ['q' => $booking->reference]);

    $this->getJson($url)->assertUnauthorized();
    $this->actingAs(User::factory()->admin()->unverified()->create())->getJson($url)->assertForbidden();
    foreach ([
        PropertyTestHelper::addStaff($property),
        User::factory()->unitOwner()->create(),
        User::factory()->create(['is_company_user' => true]),
        Partner::factory()->active()->create()->user,
    ] as $user) {
        $this->actingAs($user)->getJson($url)->assertNotFound()->assertJsonMissingPath('hits');
    }
});

test('dashboard aggregate query count does not grow with the number of properties', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    PropertyTestHelper::createProperty();
    $this->actingAs($admin);
    $url = route('admin.dashboard');
    $headers = [
        'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'admin/dashboard',
        'X-Inertia-Partial-Data' => 'summary,todo,finance',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ];

    $this->get($url, $headers)->assertOk();
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get($url, $headers)->assertOk();
    $baseline = count(DB::getQueryLog());

    Property::factory()->count(18)->create();
    DB::flushQueryLog();
    $this->get($url, $headers)->assertOk()->assertJsonPath('props.summary.propertyCount', 19)->assertJsonPath('props.finance.0.currency', 'MYR');
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual($baseline);
    DB::disableQueryLog();
});
