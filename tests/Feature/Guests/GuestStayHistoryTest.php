<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Guests\Guest;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Staff\Role;
use App\Services\Guests\Contracts\GuestStayHistory;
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

    $this->actingAs($staff)->get(route('guests.show', [$property->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'details')
            ->has('stayHistory.data', 2)
            ->where('stayHistory.data.0', [
                'id' => $current->id,
                'reference' => $current->reservation->reference,
                'roomType' => $current->roomType->name,
                'arrivalDate' => '2026-12-12',
                'departureDate' => '2026-12-14',
                'status' => 'checked_in',
                'statusLabel' => 'Checked in',
            ])
            ->where('stayHistory.data.1.id', $previous->id)
            ->where('stayHistory.data.1.status', 'checked_out'));
});

test('history pages have stable boundaries for equal arrival dates without per-stay queries', function () {
    $property = PropertyTestHelper::createProperty();
    $guest = Guest::factory()->for($property)->create();
    $staff = PropertyTestHelper::addStaff($property);
    $first = ReservationUnit::factory()->for($property)->checkedOut()->create();
    UnitGuest::factory()->for($guest)->for($first)->create();
    ReservationUnit::factory()->for($property)->checkedOut()->count(10)
        ->has(UnitGuest::factory()->for($guest), 'guests')
        ->create([
            'reservation_id' => $first->reservation_id,
            'room_type_id' => $first->room_type_id,
            'rate_plan_id' => $first->rate_plan_id,
        ]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $history = app(GuestStayHistory::class)->paginate($guest);
    DB::disableQueryLog();
    expect($history->items())->toHaveCount(10)
        ->and($history->total())->toBe(11)
        ->and(DB::getQueryLog())->toHaveCount(2);

    $this->actingAs($staff)->get(route('guests.show', [$property->code, $guest, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stayHistory.current_page', 2)
            ->where('stayHistory.last_page', 2)
            ->has('stayHistory.data', 1)
            ->where('stayHistory.data.0.id', $first->id));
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
        ->assertInertia(fn (Assert $page) => $page->where('stayHistory', null));
    $this->actingAs(PropertyTestHelper::addStaff($property))
        ->get(route('guests.show', [$property->code, $archived]))
        ->assertInertia(fn (Assert $page) => $page->where('stayHistory', null));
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
