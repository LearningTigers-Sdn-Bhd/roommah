<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Enums\Transportation\RunJobType;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Staff\Role;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\TransportVehicle;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper as Transport;

function boatBoardUrl(Property $property, bool $manifest = false): string
{
    return "/p/{$property->code}/boats".($manifest ? '/manifest' : '');
}

function boatBoardViewer(Property $property): User
{
    $role = Role::query()->create(['property_id' => $property->id, 'name' => 'Boat board viewer', 'guard_name' => 'web']);
    $role->permissions()->attach(Permission::query()->where('name', PermissionEnum::ReservationsView->value)->sole());

    return PropertyTestHelper::addStaff($property, $role);
}

/** @param array<string, mixed> $attributes */
function boatBoardLeg(ReservationUnit $unit, array $attributes = []): UnitTransportLeg
{
    return UnitTransportLeg::factory()->create([
        'reservation_unit_id' => $unit->id,
        'mode' => TransportMode::Boat,
        'charge_type' => TransportChargeType::Own,
        'transport_route_id' => null,
        'pickup_time' => null,
        ...$attributes,
    ]);
}

test('the business date shows an implicit main without creating a run', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-13']);
    $vehicle = TransportVehicle::factory()->boat()->for($property)->create(['name' => 'MV Island', 'seats' => 5]);
    $route = TransportRoute::factory()->boat()->for($property)->create(['default_vehicle_id' => $vehicle->id]);
    $departure = TransportDeparture::factory()->for($property)->create(['transport_route_id' => $route->id, 'pickup_point' => 'North jetty']);
    $captain = TransportCrewMember::factory()->for($property)->create(['name' => 'Captain Jaya']);
    $departure->crew()->attach($captain, ['property_id' => $property->id, 'in_charge' => true]);
    $unit->update(['arrival_date' => '2026-10-13', 'children' => 1]);
    $leg = boatBoardLeg($unit, [
        'charge_type' => TransportChargeType::PerPerson, 'transport_departure_id' => $departure->id,
        'note' => 'Meet at gate two', 'ticked_at' => now(),
    ]);

    $this->actingAs($staff)->get(boatBoardUrl($property).'?direction=in')
        ->assertInertia(fn (Assert $page) => $page->component('boats/index', false)->has('crew')->has('vehicles')->has('groups.0.note')
            ->where('date', '2026-10-13')->where('today', '2026-10-13')->where('direction', 'in')
            ->has('groups', 1)->where('groups.0.runId', null)->where('groups.0.isMain', true)
            ->where('groups.0.boat', 'MV Island')->where('groups.0.seats', 5)
            ->where('groups.0.crew.0.name', 'Captain Jaya')->where('groups.0.crew.0.inCharge', true)
            ->where('groups.0.pickupPoint', 'North jetty')->where('groups.0.taken', 3)->where('groups.0.boarded', 3)
            ->where('groups.0.rows.0.legId', $leg->id)->where('groups.0.rows.0.boarded', true)
            ->where('groups.0.rows.0.note', 'Meet at gate two'));
    expect(TransportRun::query()->where('property_id', $property->id)->exists())->toBeFalse();
});

test('stored sailings keep passengers on their own boat and cancellations stay off the manifest', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $mainUnit, 'plan' => $plan] = Transport::world();
    $date = '2026-10-14';
    $departure = TransportDeparture::factory()->for($property)->create();
    $main = TransportRun::factory()->forDeparture($departure)->create(['date' => $date, 'leaves_at' => '10:00:00', 'arrives_at' => '10:30:00']);
    $second = TransportRun::factory()->forDeparture($departure)->create(['date' => $date]);
    $cancelledDeparture = TransportDeparture::factory()->for($property)->out()->create(['leaves_at' => '11:00:00', 'arrives_at' => '11:30:00']);
    $cancelled = TransportRun::factory()->forDeparture($cancelledDeparture)->cancelled()->create(['date' => $date]);
    TransportRun::factory()->forDeparture($departure)->cancelled()->create(['date' => '2026-10-15']);
    $extra = TransportRun::factory()->for($property)->create(['date' => $date, 'leaves_at' => '12:00:00', 'arrives_at' => '12:30:00']);
    $secondUnit = ReservationUnit::factory()->checkedOut()->for($property)->for($plan)->create(['arrival_date' => $date, 'adults' => 1, 'children' => 1]);
    $cancelledUnit = ReservationUnit::factory()->cancelled()->for($property)->for($plan)->create(['arrival_date' => $date]);
    $mainLeg = boatBoardLeg($mainUnit, ['charge_type' => TransportChargeType::PerPerson, 'transport_departure_id' => $departure->id]);
    $otherLeg = boatBoardLeg($secondUnit, ['charge_type' => TransportChargeType::PerPerson, 'transport_departure_id' => $departure->id, 'transport_run_id' => $second->id]);
    boatBoardLeg($cancelledUnit, ['charge_type' => TransportChargeType::PerPerson, 'transport_departure_id' => $departure->id]);

    $this->actingAs($staff)->get(boatBoardUrl($property).'?date='.$date)
        ->assertInertia(fn (Assert $page) => $page->where('groups.0.runId', $second->id)->where('groups.0.isMain', false)
            ->has('groups.0.rows', 1)->where('groups.0.rows.0.legId', $otherLeg->id)
            ->where('groups.1.runId', $main->id)->where('groups.1.isMain', true)->where('groups.1.timeChanged', true)
            ->where('groups.1.leavesAt', '10:00')->has('groups.1.rows', 1)->where('groups.1.rows.0.legId', $mainLeg->id)
            ->where('groups.2.runId', $cancelled->id)->where('groups.2.cancelled', true)->has('groups.2.rows', 0)
            ->where('groups.3.runId', $extra->id)->where('groups.3.isExtra', true));

    $manifest = $this->getJson(boatBoardUrl($property, true).'?date='.$date);

    $manifest->assertOk()->assertJsonPath('totals', ['adults' => 3, 'children' => 1, 'total' => 4])
        ->assertJsonPath('groups.2.leavesAt', '12:00')->assertJsonMissing(['leavesAt' => '11:00']);
});

test('tabs separate operated boats, charter, own boats, jobs and follow-up by direction', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $charter, 'plan' => $plan] = Transport::world();
    $charter->update(['arrival_time' => '10:30:00']);
    $own = ReservationUnit::factory()->for($property)->for($plan)->create(['arrival_date' => '2026-10-14', 'departure_date' => '2026-10-17', 'arrival_time' => '11:30:00']);
    $missingOut = ReservationUnit::factory()->checkedIn()->for($property)->for($plan)->create(['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-14']);
    ReservationUnit::factory()->dayUse('2026-10-14')->for($property)->for($plan)->create();
    ReservationUnit::factory()->noShow()->for($property)->for($plan)->create(['arrival_date' => '2026-10-14']);
    TransportDeparture::factory()->out()->for($property)->create(['leaves_at' => '08:00:00', 'arrives_at' => '08:45:00']);
    TransportRun::factory()->job(RunJobType::Diesel)->for($property)->create(['date' => '2026-10-14', 'note' => 'Four drums', 'done_at' => now()]);
    TransportRun::factory()->job()->for($property)->create(['date' => '2026-10-14', 'mode' => TransportMode::Road, 'note' => 'Van only']);
    boatBoardLeg($charter, ['charge_type' => TransportChargeType::Private]);
    boatBoardLeg($own);

    $url = boatBoardUrl($property, true).'?date=2026-10-14';
    $this->actingAs($staff)->getJson($url.'&direction=other')->assertOk()->assertJsonCount(3, 'groups')
        ->assertJsonPath('groups.0.kind', 'charter')->assertJsonPath('groups.0.rows.0.time', '10:30')
        ->assertJsonPath('groups.1.kind', 'own')->assertJsonPath('groups.1.rows.0.time', '11:30')
        ->assertJsonCount(1, 'groups.2.jobs')->assertJsonPath('groups.2.jobs.0.jobType', 'diesel')
        ->assertJsonPath('groups.2.jobs.0.done', true)->assertJsonPath('totals.total', 4);
    $this->getJson($url.'&direction=out')->assertOk()->assertJsonCount(2, 'groups')
        ->assertJsonPath('groups.0.leavesAt', '08:00')->assertJsonPath('groups.1.kind', 'not_set')
        ->assertJsonCount(1, 'groups.1.rows')->assertJsonPath('groups.1.rows.0.direction', 'out')
        ->assertJsonPath('groups.1.rows.0.room', $missingOut->roomType->name);
    $this->getJson($url.'&direction=in')->assertOk()->assertJsonCount(0, 'groups');
});

test('the manifest uses the primary guest and the actual last night without exposing identity records', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    $first = Room::factory()->for($property)->create(['room_type_id' => $unit->room_type_id, 'number' => 'A-101']);
    $last = Room::factory()->for($property)->create(['room_type_id' => $unit->room_type_id, 'number' => 'A-204']);
    UnitNight::factory()->for($unit, 'reservationUnit')->create(['date' => '2026-10-14', 'room_id' => $first->id]);
    UnitNight::factory()->for($unit, 'reservationUnit')->create(['date' => '2026-10-15', 'room_id' => $last->id]);
    $companion = Guest::factory()->for($property)->create(['full_name' => 'Manifest Companion']);
    $lead = Guest::factory()->for($property)->create(['full_name' => 'Primary Sailor', 'phone' => '+60 123456789']);
    UnitGuest::factory()->for($unit, 'reservationUnit')->for($companion)->create();
    UnitGuest::factory()->primary()->for($unit, 'reservationUnit')->for($lead)->create();
    GuestIdentityDocument::factory()->for($lead)->create(['number' => '900101105555']);
    $departure = TransportDeparture::factory()->out()->for($property)->create();
    boatBoardLeg($unit, ['direction' => TransportDirection::Out, 'charge_type' => TransportChargeType::PerPerson, 'transport_departure_id' => $departure->id]);
    $url = boatBoardUrl($property, true).'?date=2026-10-16&direction=out';

    $this->actingAs($staff)->getJson($url)->assertOk()->assertJsonPath('groups.0.rows.0.leadGuest', 'Primary Sailor')
        ->assertJsonPath('groups.0.rows.0.phone', '+60 123456789')->assertJsonPath('groups.0.rows.0.room', 'A-204')
        ->assertJsonMissingPath('groups.0.rows.0.legId')->assertJsonMissingPath('groups.0.rows.0.unitId')
        ->assertJsonMissingPath('groups.0.rows.0.guestId')->assertJsonMissingPath('groups.0.departureId')
        ->assertDontSee('900101105555')->assertDontSee('Manifest Companion');

    $this->actingAs(boatBoardViewer($property))->getJson($url)->assertOk()->assertJsonPath('groups.0.rows.0.leadGuest', null)
        ->assertJsonPath('groups.0.rows.0.phone', null)->assertJsonPath('groups.0.taken', 2)->assertDontSee('Primary Sailor');
});

test('CSV includes only selected local legs and neutralizes spreadsheet formulas', function () {
    ['property' => $property, 'unit' => $local] = Transport::world();
    ['unit' => $foreign] = Transport::world();
    $localLeg = boatBoardLeg($local, ['note' => '=1+2']);
    $foreignLeg = boatBoardLeg($foreign, ['note' => 'Foreign traveller']);
    $lead = Guest::factory()->for($property)->create(['full_name' => 'Export Guest', 'phone' => '0123456789']);
    UnitGuest::factory()->primary()->for($local, 'reservationUnit')->for($lead)->create();
    TransportRun::factory()->job()->for($property)->create(['date' => '2026-10-14', 'note' => 'Unselected job']);
    $url = boatBoardUrl($property, true).'?'.http_build_query([
        'date' => '2026-10-14', 'format' => 'csv', 'rowKeys' => [$localLeg->id, $foreignLeg->id],
    ]);

    $response = $this->actingAs(boatBoardViewer($property))->get($url)->assertOk()->assertDownload('boat-manifest-2026-10-14.csv');
    $csv = $response->streamedContent();

    expect($csv)->toContain("'=1+2")->not->toContain('Foreign traveller', 'Unselected job', 'Export Guest', '0123456789');
});

test('boat reads are unavailable without boat mode, reservation permission or property membership', function (bool $manifest) {
    ['property' => $off, 'staff' => $offStaff] = Transport::world(modes: [TransportMode::Road]);
    ['property' => $on] = Transport::world();
    $noPermission = PropertyTestHelper::addStaff($on, DefaultRoleEnum::Housekeeping);
    $url = boatBoardUrl($on, $manifest);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($offStaff)->get(boatBoardUrl($off, $manifest))->assertNotFound();
    $this->get($url)->assertNotFound();
    $this->actingAs($noPermission)->get($url)->assertForbidden();
})->with(['board' => [false], 'manifest' => [true]]);

test('boat reads reject invalid query filters', function (bool $manifest, array $query, array $errors) {
    ['property' => $property, 'staff' => $staff] = Transport::world();

    $this->actingAs($staff)->getJson(boatBoardUrl($property, $manifest).'?'.http_build_query($query))
        ->assertUnprocessable()->assertJsonValidationErrors($errors);
})->with([
    'board day and tab' => [false, ['date' => '2026-02-30', 'direction' => 'up'], ['date', 'direction']],
    'manifest file and selection' => [true, ['format' => 'html', 'rowKeys' => [-1]], ['format', 'rowKeys.0']],
]);
