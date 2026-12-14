<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Models\Guests\Guest;
use App\Models\Property\PropertyGroup;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Staff\Role;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('group membership reveals only live properties the user was given', function (): void {
    $group = PropertyGroup::factory()->create();
    $secondGroup = PropertyGroup::factory()->create();
    $first = PropertyTestHelper::createProperty(live: true);
    $second = PropertyTestHelper::createProperty(live: true);
    $hidden = PropertyTestHelper::createProperty(live: true);
    foreach ([$first, $second, $hidden] as $property) {
        $property->forceFill(['property_group_id' => $group->id])->save();
    }
    $user = PropertyTestHelper::addStaff($first);
    $dashboard = route('group.dashboard', $group);

    $this->actingAs($user)->get($dashboard)->assertNotFound();
    PropertyTestHelper::addStaff($second, user: $user);
    $this->get(route('group.index'))->assertInertia(fn (Assert $page) => $page->has('groups', 1)->where('groups.0.propertyCount', 2));
    $this->get($dashboard)->assertInertia(fn (Assert $page) => $page
        ->component('group/dashboard')->has('properties', 2)
        ->loadDeferredProps(fn (Assert $partial) => $partial->has('dashboard', 2)));
    $this->get(route('group.dashboard', $secondGroup))->assertNotFound();
    $this->get(route('group.reservations', ['propertyGroup' => $group, 'property' => $hidden->code]))->assertNotFound();

    $second->forceFill(['status' => 'suspended', 'suspended_from_status' => 'live', 'suspended_at' => now()])->save();
    $this->get($dashboard)->assertNotFound();
});

test('bookings hide guest identities and guest search at a property without guest permission', function (): void {
    $group = PropertyGroup::factory()->create();
    $first = PropertyTestHelper::createProperty(live: true);
    $second = PropertyTestHelper::createProperty(live: true);
    $third = PropertyTestHelper::createProperty(live: true);
    foreach ([$first, $second, $third] as $property) {
        $property->forceFill(['property_group_id' => $group->id])->save();
    }

    $user = PropertyTestHelper::addStaff($first);
    $limited = Role::query()->create(['property_id' => $second->id, 'name' => 'Bookings without guest identity', 'guard_name' => 'web']);
    $limited->givePermissionTo(PermissionEnum::ReservationsView->value);
    PropertyTestHelper::addStaff($second, $limited, $user);

    $forbiddenName = Guest::factory()->for($second)->create(['full_name' => 'Hidden Tourist']);
    $public = Reservation::factory()->for($first)->create();
    $private = Reservation::factory()->for($second)->create(['booker_guest_id' => $forbiddenName->id]);
    Reservation::factory()->for($third)->create();
    ReservationUnit::factory()->for($first)->for($public)->create(['arrival_date' => '2026-12-01']);
    ReservationUnit::factory()->for($second)->for($private)->create(['arrival_date' => '2026-12-02']);

    $url = route('group.reservations', $group);
    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->component('group/reservations')->where('bookings.total', 2)
        ->where('bookings.data.0.reference', $public->reference)
        ->where('bookings.data.1.reference', $private->reference)
        ->where('bookings.data.1.booker', null));
    $this->get(route('group.reservations', ['propertyGroup' => $group, 'search' => 'Hidden Tourist']))
        ->assertInertia(fn (Assert $page) => $page->where('bookings.total', 0));

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get($url)->assertOk();
    $baseline = count(DB::getQueryLog());
    Reservation::factory()->for($first)->count(10)->create();
    DB::flushQueryLog();
    $this->get($url)->assertOk();
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual($baseline);
    DB::disableQueryLog();
});

test('group performance and forecasts sum only money denominated in the same currency', function (): void {
    $group = PropertyGroup::factory()->create();
    $first = FrontDeskTestHelper::setupProperty('2026-12-12')['property'];
    $second = FrontDeskTestHelper::setupProperty('2026-12-12')['property'];
    $user = PropertyTestHelper::addStaff($first);
    PropertyTestHelper::addStaff($second, user: $user);

    foreach ([[$first, 'MYR', '125.00'], [$second, 'USD', '215.00']] as [$property, $currency, $amount]) {
        $property->forceFill(['property_group_id' => $group->id])->save();
        $property->settings()->update(['currency' => $currency]);
        $unit = ReservationUnit::factory()->for($property)->create(['arrival_date' => '2026-12-12', 'departure_date' => '2026-12-13']);
        UnitNight::factory()->for($unit)->create(['amount' => $amount, 'base_amount' => $amount]);
    }

    $this->actingAs($user)->get(route('group.reports', ['propertyGroup' => $group, 'from' => '2026-12-12', 'to' => '2026-12-12']))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $data) => $data
            ->has('report.currencyTotals', 2)
            ->where('report.currencyTotals.0.currency', 'MYR')->where('report.currencyTotals.0.totals.room_charges', '125.00')
            ->where('report.currencyTotals.1.currency', 'USD')->where('report.currencyTotals.1.totals.room_charges', '215.00')));

    $this->get(route('group.forecast', ['propertyGroup' => $group, 'start_month' => '2026-12', 'months' => 1]))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $data) => $data
            ->where('forecast.currencyTotals.0.periods.0.period', '2026-12')
            ->where('forecast.currencyTotals.0.periods.0.figures.room_charges', '125.00')
            ->where('forecast.currencyTotals.1.periods.0.figures.room_charges', '215.00')));

    $second->settings()->update(['currency' => 'MYR']);
    $this->get(route('group.reports', ['propertyGroup' => $group, 'from' => '2026-12-12', 'to' => '2026-12-12']))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $data) => $data
            ->has('report.currencyTotals', 1)->where('report.currencyTotals.0.totals.room_charges', '340.00')));
    $this->getJson(route('group.forecast', ['propertyGroup' => $group, 'months' => 25]))->assertJsonValidationErrors('months');
    $this->get(route('group.property-reports', ['propertyGroup' => $group, 'report' => 'police-report']))->assertNotFound();
});
