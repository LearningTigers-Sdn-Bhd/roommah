<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Guests\Guest;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Staff\Role;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('a guest profile shows actual stays as an occupant, latest arrival first', function () {
    $property = PropertyTestHelper::createProperty();
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $guest = Guest::factory()->for($property)->create();
    $unit = ReservationUnit::factory()->for($property);
    $current = $unit->checkedIn()->create(['arrival_date' => '2026-12-12', 'departure_date' => '2026-12-14']);
    $previous = $unit->checkedOut()->dayUse('2026-11-20')->create();
    UnitGuest::factory()->for($guest)->for($current)->create();
    UnitGuest::factory()->for($guest)->for($previous)->primary()->create();
    UnitGuest::factory()->for($guest)->for($unit->noShow()->create())->create();
    UnitGuest::factory()->for($guest)->for($unit->create())->create();

    $bookedForOthers = Reservation::factory()->for($property)->create(['booker_guest_id' => $guest->id]);
    $otherUnit = $unit->for($bookedForOthers)->checkedOut()->create();
    UnitGuest::factory()->for($otherUnit)->create();

    $this->actingAs($staff)->get(route('guests.stays.index', [$property->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'stays')
            ->has('stays', 2)
            ->where('stays.0.unitId', $current->id)
            ->where('stays.0.reference', $current->reservation->reference)
            ->where('stays.0.status', 'checked_in')
            ->where('stays.0.nights', 2)
            ->where('stays.0.spend', null)
            ->where('stays.1.unitId', $previous->id)
            ->where('stays.1.isDayUse', true)
            ->where('stays.1.spend', '0.00')
            ->where('staySummary.stays', 2)
            ->where('staySummary.dayUses', 1)
            ->where('staySummary.inHouse', true));

    $this->get(route('guests.index', [$property->code, 'filter' => ['returning' => 'returning'], 'sort' => '-stays']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('guests.data', 1)
            ->where('guests.data.0.id', $guest->id)
            ->where('guests.data.0.stays', 2)
            ->where('statusCounts.all', 1));
});

test('an archived profile or a guest viewer without reservation access gets no stay history', function () {
    $property = PropertyTestHelper::createProperty();
    $guest = Guest::factory()->for($property)->create();
    $archived = Guest::factory()->for($property)->anonymized()->create();
    $unit = ReservationUnit::factory()->for($property)->checkedOut()->create();
    UnitGuest::factory()->for($guest)->for($unit)->create();
    UnitGuest::factory()->for($archived)->for($unit)->create();
    $viewer = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Finance)->sole();
    $viewer->revokePermissionTo(PermissionEnum::ReservationsView->value);

    $this->actingAs(PropertyTestHelper::addStaff($property, $viewer))
        ->get(route('guests.show', [$property->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page->where('staySummary', null));
    $this->actingAs(PropertyTestHelper::addStaff($property))
        ->get(route('guests.show', [$property->code, $archived]))
        ->assertInertia(fn (Assert $page) => $page->where('staySummary', null));
});

test('stay history cannot be read without guest access or through another property', function () {
    $property = PropertyTestHelper::createProperty();
    $guest = Guest::factory()->for($property)->create();
    $other = PropertyTestHelper::createProperty();

    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping))
        ->get(route('guests.show', [$property->code, $guest]))->assertForbidden();
    $this->actingAs(PropertyTestHelper::addStaff($other))
        ->get(route('guests.show', [$other->code, $guest]))->assertNotFound();
});

test('the stay history costs the same queries for one stay or many', function () {
    $property = PropertyTestHelper::createProperty();
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $guest = Guest::factory()->for($property)->create();
    $add = fn () => UnitGuest::factory()->for($guest)->for(ReservationUnit::factory()->for($property)->checkedOut()->create())->create();
    $count = function () use ($property, $guest, $staff): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($staff)->get(route('guests.stays.index', [$property->code, $guest]))->assertOk();

        return count(DB::getQueryLog());
    };
    $add();
    $count();
    $one = $count();
    $add();
    $add();

    expect($count())->toBe($one);
});
