<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('request filters include historical assignments while new work uses only active rooms and staff', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $former = PropertyTestHelper::addStaff($other);
    PropertyMembership::factory()->for($property)->for($former)->deactivated()->create();
    PropertyMembership::factory()->for($property)->for(User::factory()->deactivated())->create();
    $room = Room::factory()->for($property)->create(['number' => '101']);
    $archived = Room::factory()->for($property)->archived()->create(['number' => '102']);
    $foreign = Room::factory()->for($other)->create();
    GuestRequest::factory()->for($other)->for($foreign)->create(['assigned_to' => $former->id]);
    GuestRequest::factory()->for($property)->for($room)->create();
    $match = GuestRequest::factory()->for($property)->for($archived)->create(['assigned_to' => $former->id]);

    $this->actingAs($owner)->get(route('guest-requests.index', [
        'property' => $property, 'status' => 'active', 'type' => 'housekeeping',
        'room_id' => $archived->id, 'assigned_to' => $former->id,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.status', 'active')->where('filters.type', 'housekeeping')
        ->where('filters.room_id', (string) $archived->id)->where('filters.assigned_to', (string) $former->id)
        ->where('counts.active', 2)->has('requests', 1)->where('requests.0.id', $match->id)
        ->has('roomFilters', 2)->where('roomFilters.1.label', '102 (archived)')
        ->where('assigneeFilters', [['value' => (string) $former->id, 'label' => $former->name]])
        ->where('rooms', [['value' => (string) $room->id, 'label' => '101']])
        ->where('staff', [['id' => $owner->id, 'name' => $owner->name]]));

    $this->get(route('guest-requests.index', $other))->assertNotFound();
    $this->getJson(route('guest-requests.index', [
        'property' => $property, 'room_id' => -1, 'assigned_to' => ['bad'], 'status' => 'unknown',
        'type' => 'unknown', 'stay_reference' => ['bad'],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['room_id', 'assigned_to', 'status', 'type', 'stay_reference']);
});

test('only managers with reservation access see stays, with past stays limited to an exact property reference', function () {
    $this->travelTo('2026-12-13 10:00:00');
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $desk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    $booking = Reservation::factory()->for($property)->create(['reference' => 'RES-101']);
    $stay = ReservationUnit::factory()->for($property)->for($booking)->checkedIn()->create();
    $old = ReservationUnit::factory()->for($property)->for($booking)->checkedOut()->create();
    ReservationUnit::factory()->for($property)->for($booking)->checkedOut()->create();
    $foreign = Reservation::factory()->for($other)->create(['reference' => $booking->reference]);
    ReservationUnit::factory()->for($other)->for($foreign)->checkedOut()->create();
    ReservationUnit::factory()->for($property)->for($booking)->cancelled()->create();
    foreach (['2026-12-12' => '101', '2026-12-13' => '102'] as $day => $number) {
        $room = Room::factory()->for($property)->create(['room_type_id' => $stay->room_type_id, 'number' => $number]);
        UnitNight::factory()->for($stay)->for($room)->create(['date' => $day]);
    }

    $url = route('guest-requests.index', $property);
    $this->actingAs($finance)->get($url)->assertForbidden();
    $this->actingAs($desk)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->missing('matchedStays')
        ->where('stays', [['value' => (string) $stay->id, 'label' => 'RES-101 · Room 102']]));

    $headers = [
        'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'guest-requests/index',
        'X-Inertia-Partial-Data' => 'matchedStays', 'X-Inertia-Version' => Inertia::getVersion(),
    ];
    $lookup = route('guest-requests.index', ['property' => $property, 'stay_reference' => $booking->reference]);
    $this->get($lookup, $headers)->assertOk()->assertJsonCount(2, 'props.matchedStays')
        ->assertJsonPath('props.matchedStays.0.value', (string) $old->id)
        ->assertJsonPath('props.matchedStays.0.label', 'RES-101 · Stay 1')
        ->assertJsonPath('props.matchedStays.1.label', 'RES-101 · Stay 2');
    $this->get(route('guest-requests.index', ['property' => $property, 'stay_reference' => 'RES-']), $headers)
        ->assertOk()->assertJsonCount(0, 'props.matchedStays');
    $this->actingAs($housekeeper)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('rooms', 0)->has('staff', 0)->has('stays', 0)->has('roomFilters', 0)->has('assigneeFilters', 0));
    $this->get($lookup, $headers)->assertOk()->assertJsonCount(0, 'props.matchedStays');
});
