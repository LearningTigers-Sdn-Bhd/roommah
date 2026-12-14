<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Enums\Transportation\RunJobType;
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
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\TransportVehicle;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper as Transport;

/** @param array<string, mixed> $query */
function transferBoardUrl(Property $property, array $query = [], bool $manifest = false): string
{
    return route($manifest ? 'transfers.manifest' : 'transfers.index', ['property' => $property->code, ...$query]);
}

function transferBoardViewer(Property $property): User
{
    $role = Role::query()->create(['property_id' => $property->id, 'name' => 'Transfer viewer', 'guard_name' => 'web']);
    $role->permissions()->attach(Permission::query()->where('name', PermissionEnum::ReservationsView->value)->sole());

    return PropertyTestHelper::addStaff($property, $role);
}

/** @param array<string, mixed> $attributes */
function transferBoardLeg(ReservationUnit $unit, array $attributes = []): UnitTransportLeg
{
    return UnitTransportLeg::factory()->create(['reservation_unit_id' => $unit->id, ...$attributes]);
}

/** @param array<string, mixed> $attributes */
function transferBoardRun(Property $property, array $attributes = []): TransportRun
{
    return TransportRun::factory()->for($property)->create([
        'mode' => TransportMode::Road, 'date' => '2026-10-14', 'arrives_at' => null, ...$attributes,
    ]);
}

test('the business date groups road parts by van, keeps outside drivers grouped and counts each room once', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit, 'plan' => $plan] = Transport::world();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-14']);
    $van = TransportVehicle::factory()->for($property)->create(['name' => 'Van 1', 'active' => false, 'seats' => 8]);
    $driver = TransportCrewMember::factory()->for($property)->create(['name' => 'Driver Ali']);
    $guide = TransportCrewMember::factory()->for($property)->create(['name' => 'Guide Siti']);
    $outsideDriver = TransportCrewMember::factory()->for($property)->create(['name' => 'Driver Din', 'works_for' => 'Kina Tours']);
    $outsideDriver->delete();
    $early = transferBoardRun($property, ['vehicle_id' => $van->id, 'leaves_at' => '09:30:00']);
    $early->crew()->attach([
        $driver->id => ['property_id' => $property->id, 'in_charge' => true],
        $guide->id => ['property_id' => $property->id, 'in_charge' => false],
    ]);
    $outside = transferBoardRun($property, ['leaves_at' => '11:30:00']);
    $outside->crew()->attach($outsideDriver, ['property_id' => $property->id, 'in_charge' => true]);
    $withoutVan = transferBoardRun($property, ['leaves_at' => '12:00:00']);
    $withoutVan->crew()->attach($driver, ['property_id' => $property->id, 'in_charge' => true]);
    $route = TransportRoute::factory()->for($property)->create(['name' => 'Airport to lodge', 'place' => 'Terminal 2', 'minutes' => 75]);
    $route->delete();
    $first = transferBoardLeg($unit, ['transport_route_id' => $route->id, 'transport_run_id' => $early->id, 'pickup_time' => '09:30:00']);
    $second = transferBoardLeg($unit, [
        'part' => 2, 'transport_run_id' => $outside->id, 'pickup_time' => '11:30:00', 'handover_note' => 'Meet at Mile 32',
        'flight_number' => 'AK 6231', 'bags' => 4, 'ticked_at' => now(),
    ]);
    $leaving = ReservationUnit::factory()->checkedOut()->for($property)->for($plan)->create(['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-14']);
    $local = ReservationUnit::factory()->checkedIn()->for($property)->for($plan)->create(['arrival_date' => '2026-10-14', 'departure_date' => '2026-10-16']);
    $out = transferBoardLeg($leaving, ['direction' => TransportDirection::Out, 'pickup_time' => '10:00:00']);
    $noVan = transferBoardLeg($local, ['transport_run_id' => $withoutVan->id, 'pickup_time' => '12:00:00']);
    foreach ([ReservationUnit::factory()->cancelled(), ReservationUnit::factory()->noShow()] as $factory) {
        $closed = $factory->for($property)->for($plan)->create(['arrival_date' => '2026-10-14', 'departure_date' => '2026-10-16']);
        transferBoardLeg($closed);
    }
    transferBoardLeg($unit, ['direction' => TransportDirection::Out]);
    ['unit' => $foreign] = Transport::world();
    transferBoardLeg($foreign, ['note' => 'Foreign guest pickup']);

    $this->actingAs($staff)->get(transferBoardUrl($property, ['view' => 'vans']))
        ->assertInertia(fn (Assert $page) => $page->component('transfers/index', false)
            ->where('date', '2026-10-14')->where('today', '2026-10-14')->where('view', 'vans')
            ->where('summary', ['guests' => 6, 'trips' => 2, 'noVan' => 2])
            ->has('groups', 3)->where('groups.0.runId', $early->id)->where('groups.0.endsAt', '10:45')
            ->where('groups.0.guide.name', 'Guide Siti')->where('groups.0.rows.0.legId', $first->id)
            ->where('groups.0.rows.0.routeName', 'Airport to lodge')->where('groups.0.rows.0.place', 'Terminal 2')
            ->where('groups.1.runId', $outside->id)->where('groups.1.vehicle', null)->where('groups.1.driver.worksFor', 'Kina Tours')
            ->where('groups.1.rows.0.legId', $second->id)->where('groups.1.rows.0.part', 2)->where('groups.1.rows.0.partCount', 2)
            ->where('groups.1.rows.0.handoverNote', 'Meet at Mile 32')->where('groups.1.rows.0.flightNumber', 'AK 6231')
            ->where('groups.1.rows.0.bags', 4)->where('groups.1.rows.0.ticked', true)
            ->where('groups.2.kind', 'no_van')->has('groups.2.rows', 2)->where('groups.2.rows.0.legId', $out->id)
            ->where('groups.2.rows.1.legId', $noVan->id)->where('vehicles.0.active', false)->has('crew', 2));
});

test('van seats, run overlap and job overlap are computed per vehicle using the longest route and excluding the end minute', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit, 'plan' => $plan] = Transport::world();
    $van = TransportVehicle::factory()->for($property)->create(['seats' => 3]);
    $jobOnlyVan = TransportVehicle::factory()->for($property)->create(['active' => false]);
    $long = TransportRoute::factory()->for($property)->create(['minutes' => 75]);
    $short = TransportRoute::factory()->for($property)->create(['minutes' => 30]);
    $early = transferBoardRun($property, ['vehicle_id' => $van->id, 'leaves_at' => '09:00:00']);
    $overlapping = transferBoardRun($property, ['vehicle_id' => $van->id, 'leaves_at' => '10:00:00']);
    $later = transferBoardRun($property, ['vehicle_id' => $van->id, 'leaves_at' => '10:30:00']);
    transferBoardLeg($unit, ['transport_route_id' => $short->id, 'transport_run_id' => $early->id, 'pickup_time' => '09:00:00']);
    foreach ([[$early, $long], [$overlapping, $short], [$later, $short]] as [$run, $route]) {
        $passengers = ReservationUnit::factory()->for($property)->for($plan)->create(['arrival_date' => '2026-10-14', 'departure_date' => '2026-10-16']);
        transferBoardLeg($passengers, ['transport_route_id' => $route->id, 'transport_run_id' => $run->id, 'pickup_time' => $run->leaves_at]);
    }
    $job = fn (TransportVehicle $vehicle, string $time, array $attributes = []): TransportRun => TransportRun::factory()->job(RunJobType::Diesel)->for($property)
        ->create(['mode' => TransportMode::Road, 'date' => '2026-10-14', 'leaves_at' => $time, 'vehicle_id' => $vehicle->id, ...$attributes]);
    $during = $job($van, '09:50:00', ['done_at' => now()]);
    $otherVehicle = $job($jobOnlyVan, '09:50:00');
    $atEnd = $job($van, '10:15:00');
    TransportRun::factory()->job()->for($property)->create(['date' => '2026-10-14']);
    $job($van, '09:30:00', ['date' => '2026-10-15']);
    ['property' => $otherProperty] = Transport::world();
    TransportRun::factory()->job()->for($otherProperty)->create(['mode' => TransportMode::Road, 'date' => '2026-10-14', 'leaves_at' => '08:00:00']);

    $this->actingAs($staff)->get(transferBoardUrl($property, ['date' => '2026-10-14']))
        ->assertInertia(fn (Assert $page) => $page->has('groups', 3)->has('vehicles', 2)->has('jobs', 3)
            ->where('groups.0.taken', 4)->where('groups.0.seats', 3)->where('groups.0.overSeats', true)
            ->where('groups.0.endsAt', '10:15')->where('groups.0.clashesWith', [$overlapping->id])->where('groups.0.jobClashes', [$during->id])
            ->where('groups.1.clashesWith', [$early->id])->where('groups.1.jobClashes', [$atEnd->id])
            ->where('groups.2.clashesWith', [])->where('groups.2.jobClashes', [])
            ->where('jobs.0.runId', $during->id)->where('jobs.0.jobType', 'diesel')->where('jobs.0.done', true)->where('jobs.0.clashesWith', [$early->id])
            ->where('jobs.1.runId', $otherVehicle->id)->where('jobs.1.clashesWith', [])
            ->where('jobs.2.runId', $atEnd->id)->where('jobs.2.clashesWith', [$overlapping->id]));
});

test('manifest sections group matching van and driver and expose guest details only with guests.view', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    $unit->update(['adults' => 3]);
    $last = Room::factory()->for($property)->create(['room_type_id' => $unit->room_type_id, 'number' => 'A-204']);
    UnitNight::factory()->for($unit, 'reservationUnit')->create(['date' => '2026-10-15', 'room_id' => $last->id]);
    $companion = Guest::factory()->for($property)->create(['full_name' => 'Manifest Companion', 'nationality_code' => 'GB', 'date_of_birth' => null]);
    $lead = Guest::factory()->for($property)->create(['full_name' => 'Primary Traveller', 'phone' => '+60 123456789', 'nationality_code' => 'DE', 'date_of_birth' => '1990-10-17']);
    UnitGuest::factory()->for($unit, 'reservationUnit')->for($companion)->create();
    UnitGuest::factory()->primary()->for($unit, 'reservationUnit')->for($lead)->create();
    GuestIdentityDocument::factory()->for($lead)->create(['number' => '900101105555']);
    $van = TransportVehicle::factory()->for($property)->create(['name' => 'Van 1', 'registration' => 'SA 1234 B']);
    $driver = TransportCrewMember::factory()->for($property)->create(['name' => 'Ali', 'works_for' => 'Kina Tours']);
    transferBoardLeg($unit, ['direction' => TransportDirection::Out, 'pickup_time' => '08:00:00']);
    foreach ([2 => '09:00:00', 3 => '11:00:00'] as $part => $time) {
        $run = transferBoardRun($property, ['date' => '2026-10-16', 'direction' => TransportDirection::Out, 'leaves_at' => $time, 'vehicle_id' => $van->id]);
        $run->crew()->attach($driver, ['property_id' => $property->id, 'in_charge' => true]);
        transferBoardLeg($unit, [
            'direction' => TransportDirection::Out, 'part' => $part, 'transport_run_id' => $run->id, 'pickup_time' => $time,
            'handover_note' => 'Mile 32', 'bags' => 2,
        ]);
    }
    $query = ['date' => '2026-10-16'];
    $url = transferBoardUrl($property, $query, manifest: true);

    $this->actingAs($staff)->getJson($url)->assertOk()->assertJsonCount(2, 'groups')
        ->assertJsonPath('groups.0.title', 'Van 1 · SA 1234 B · Ali (Kina Tours)')
        ->assertJsonPath('groups.0.transfers', 2)->assertJsonPath('groups.0.rows.0.pickup', '09:00')
        ->assertJsonPath('groups.0.rows.0.part', '2 of 3')->assertJsonPath('groups.0.rows.0.handover', 'Mile 32')
        ->assertJsonPath('groups.0.rows.0.room', 'A-204')->assertJsonPath('groups.0.rows.0.direction', 'Transfer out')
        ->assertJsonPath('groups.0.rows.0.leadGuest', 'Primary Traveller')->assertJsonPath('groups.0.rows.0.phone', '+60 123456789')
        ->assertJsonPath('groups.0.rows.0.party', 'Primary Traveller (DE, 35) · Manifest Companion (GB) · +1 not named')
        ->assertJsonPath('groups.1.title', 'Vehicle and driver not set')->assertJsonPath('totals', ['adults' => 9, 'children' => 0, 'total' => 9, 'bags' => 4])
        ->assertJsonMissingPath('groups.0.rows.0.legId')->assertDontSee('900101105555');
    $this->get(transferBoardUrl($property, $query))->assertInertia(fn (Assert $page) => $page
        ->where('groups.0.rows.0.leadGuest', 'Primary Traveller')->where('groups.0.rows.0.phone', null));

    $this->actingAs(transferBoardViewer($property))->getJson($url)->assertOk()
        ->assertJsonPath('groups.0.rows.0.leadGuest', null)->assertJsonPath('groups.0.rows.0.phone', null)->assertJsonPath('groups.0.rows.0.party', null)
        ->assertDontSee('Primary Traveller')->assertDontSee('Manifest Companion');
    $this->get(transferBoardUrl($property, $query))->assertInertia(fn (Assert $page) => $page
        ->where('can.viewGuests', false)->where('groups.0.rows.0.leadGuest', null));
    $this->get(transferBoardUrl($property, $query + ['format' => 'pdf'], manifest: true))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('CSV keeps selected local parts, preserves their true part count and neutralizes formula text', function () {
    ['property' => $property, 'unit' => $local] = Transport::world();
    ['unit' => $foreign] = Transport::world();
    transferBoardLeg($local, ['note' => 'Other local part']);
    $localLeg = transferBoardLeg($local, ['part' => 2, 'note' => '=1+2', 'handover_note' => 'Gate two']);
    $foreignLeg = transferBoardLeg($foreign, ['note' => 'Foreign traveller']);
    $lead = Guest::factory()->for($property)->create(['full_name' => 'Export Guest', 'phone' => '0123456789']);
    UnitGuest::factory()->primary()->for($local, 'reservationUnit')->for($lead)->create();
    TransportRun::factory()->job()->for($property)->create(['mode' => TransportMode::Road, 'date' => '2026-10-14', 'note' => 'Van job']);
    $url = transferBoardUrl($property, [
        'date' => '2026-10-14', 'format' => 'csv', 'rowKeys' => [$localLeg->id, $foreignLeg->id],
    ], manifest: true);

    $response = $this->actingAs(transferBoardViewer($property))->get($url)->assertOk()->assertDownload('transfer-manifest-2026-10-14.csv');
    expect($response->streamedContent())->toContain('2 of 2', 'Gate two', "'=1+2")
        ->not->toContain('Foreign traveller', 'Other local part', 'Export Guest', '0123456789', 'Van job');

    $foreignOnly = transferBoardUrl($property, ['date' => '2026-10-14', 'rowKeys' => [$foreignLeg->id]], manifest: true);
    $this->getJson($foreignOnly)->assertOk()->assertJsonCount(0, 'groups')->assertJsonPath('totals.total', 0);
});

test('transfer reads require authentication, land mode, property membership and reservation permission', function (bool $manifest) {
    ['property' => $off, 'staff' => $offStaff] = Transport::world(modes: [TransportMode::Boat]);
    ['property' => $on] = Transport::world();
    $noPermission = PropertyTestHelper::addStaff($on, DefaultRoleEnum::Housekeeping);
    $url = transferBoardUrl($on, manifest: $manifest);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($offStaff)->get(transferBoardUrl($off, manifest: $manifest))->assertNotFound();
    $this->get($url)->assertNotFound();
    $this->actingAs($noPermission)->get($url)->assertForbidden();
})->with(['board' => [false], 'manifest' => [true]]);

test('transfer reads reject invalid dates, views, formats and selections', function (bool $manifest, array $query, array $errors) {
    ['property' => $property, 'staff' => $staff] = Transport::world();

    $this->actingAs($staff)->getJson(transferBoardUrl($property, $query, manifest: $manifest))
        ->assertUnprocessable()->assertJsonValidationErrors($errors);
})->with([
    'board date and view' => [false, ['date' => '2026-02-30', 'view' => 'map'], ['date', 'view']],
    'manifest format and selection' => [true, ['format' => 'html', 'rowKeys' => [-1]], ['format', 'rowKeys.0']],
]);
