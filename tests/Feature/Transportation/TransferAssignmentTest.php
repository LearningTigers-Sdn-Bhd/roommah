<?php

declare(strict_types=1);

use App\Actions\FrontDesk\CancelUnit;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\Transportation\SetTransportLeg;
use App\Data\Transportation\TransportLegData;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\TransportVehicle;
use App\Models\Transportation\UnitTransportLeg;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper as Transport;

test('transfer parts preserve their charges when assigned to a van and close the gap when cleared', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    $fare = Transport::fare($property, 'Airport van');
    $route = Transport::road($property, $fare);
    $van = TransportVehicle::factory()->for($property)->create();
    $driver = TransportCrewMember::factory()->for($property)->create();
    $guide = TransportCrewMember::factory()->for($property)->create();
    $set = app(SetTransportLeg::class);
    $first = $set($staff, $unit, new TransportLegData(TransportMode::Road, TransportDirection::In, TransportChargeType::PerPerson,
        routeId: $route->id, time: '08:00'))->leg;
    $second = $set($staff, $unit, new TransportLegData(TransportMode::Road, TransportDirection::In, TransportChargeType::PerPerson,
        routeId: $route->id, time: '08:30', part: 2, handoverNote: 'Change at jetty'))->leg;
    $oldFare = $second->addOns()->sole()->id;
    $url = "/p/{$property->code}";
    $this->actingAs($staff)->put("{$url}/transfers/run", ['leg_ids' => [$first->id, $second->id], 'vehicle_id' => $van->id,
        'driver_id' => $driver->id, 'guide_id' => $guide->id, 'pickup_time' => '08:45'])->assertSessionHasNoErrors();

    $run = TransportRun::query()->sole();
    expect($run->leaves_at)->toBe('08:45:00');
    expect($run->crew()->wherePivot('in_charge', true)->sole()->id)->toBe($driver->id);
    expect($run->crew()->wherePivot('in_charge', false)->sole()->id)->toBe($guide->id);
    expect($second->refresh()->transport_run_id)->toBe($run->id);
    expect($second->addOns()->sole()->id)->toBe($oldFare);

    $legUrl = "{$url}/reservations/{$unit->reservation_id}/units/{$unit->id}/transport/road/in";
    $this->delete($legUrl)->assertSessionHasNoErrors();
    expect($second->refresh()->part)->toBe(1)->and($second->handover_note)->toBe('Change at jetty');
    $this->delete($legUrl)->assertSessionHasNoErrors();
    expect(TransportRun::query()->exists())->toBeFalse();
    expect($unit->addOns()->exists())->toBeFalse();
});

test('a foreign or closed leg refuses the whole van assignment without changing local legs', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    $van = TransportVehicle::factory()->for($property)->create();
    $leg = UnitTransportLeg::factory()->for($unit, 'unit')->create();
    $foreign = UnitTransportLeg::factory()->create();
    $closedUnit = ReservationUnit::factory()->for($property)->create(['status' => UnitStatus::Cancelled]);
    $closed = UnitTransportLeg::factory()->for($closedUnit, 'unit')->create();
    $url = "/p/{$property->code}/transfers/run";
    $this->actingAs($staff)->putJson($url, ['leg_ids' => [$leg->id, $foreign->id], 'vehicle_id' => $van->id])->assertNotFound();
    $this->putJson($url, ['leg_ids' => [$leg->id, $closed->id], 'vehicle_id' => $van->id])
        ->assertUnprocessable()->assertJsonPath('error.code', 'unit_not_open');
    expect($leg->refresh()->transport_run_id)->toBeNull();
    expect(TransportRun::query()->exists())->toBeFalse();
});

test('moving a booked stay moves its assigned van run and retains the booked fare', function () {
    $ctx = FrontDeskTestHelper::setupProperty('2026-10-14', autoAssign: false);
    $property = $ctx['property'];
    $staff = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(Transportation::class, ['road']);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-10-14', '2026-10-16')['unit'];
    $fare = Transport::fare($property, 'Airport van');
    $route = Transport::road($property, $fare);
    $leg = app(SetTransportLeg::class)($staff, $unit, new TransportLegData(TransportMode::Road, TransportDirection::In, TransportChargeType::PerPerson,
        routeId: $route->id, time: '08:00'))->leg;
    $addOn = $leg->addOns()->sole();
    $van = TransportVehicle::factory()->for($property)->create();
    $url = "/p/{$property->code}/transfers/{$leg->id}/assign";
    $this->actingAs($staff)->put($url, ['vehicle_id' => $van->id])->assertSessionHasNoErrors();
    $old = $leg->refresh()->transport_run_id;

    $result = app(ChangeUnitDates::class)($staff, $unit, CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse('2026-10-16'));

    expect($result->isRefused())->toBeFalse();
    $run = $leg->refresh()->run;
    expect($run->date->toDateString())->toBe('2026-10-15')->and($run->vehicle_id)->toBe($van->id);
    expect($leg->addOns()->sole()->id)->toBe($addOn->id);
    expect(TransportRun::query()->whereKey($old)->exists())->toBeFalse();
});

test('changing the time recreates the assigned van run and cancellation removes the empty run', function () {
    $ctx = FrontDeskTestHelper::setupProperty('2026-10-14', autoAssign: false);
    $property = $ctx['property'];
    $staff = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(Transportation::class, ['road']);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-10-14', '2026-10-16')['unit'];
    $route = Transport::road($property, Transport::fare($property, 'Airport van'));
    $van = TransportVehicle::factory()->for($property)->create();
    $set = app(SetTransportLeg::class);
    $leg = $set($staff, $unit, new TransportLegData(TransportMode::Road, TransportDirection::In, TransportChargeType::PerPerson,
        routeId: $route->id, time: '08:00'))->leg;
    $this->actingAs($staff)->put("/p/{$property->code}/transfers/{$leg->id}/assign", ['vehicle_id' => $van->id])->assertSessionHasNoErrors();
    $old = $leg->refresh()->transport_run_id;

    $set($staff, $unit, new TransportLegData(TransportMode::Road, TransportDirection::In, TransportChargeType::PerPerson,
        routeId: $route->id, time: '11:00'));

    $run = TransportRun::query()->sole();
    expect($run->id)->not->toBe($old)->and($run->vehicle_id)->toBe($van->id)->and($run->leaves_at)->toBe('11:00:00');
    expect($leg->refresh()->transport_run_id)->toBe($run->id);
    expect(app(CancelUnit::class)($staff, $unit, doNotCharge: true, reason: 'Guest cancelled')->isRefused())->toBeFalse();
    expect(TransportRun::query()->exists())->toBeFalse();
    expect($unit->addOns()->exists())->toBeFalse();
});

test('assignment requires reservation permission and returns 404 with Road disabled', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    $leg = UnitTransportLeg::factory()->for($unit, 'unit')->create();
    $url = "/p/{$property->code}/transfers/{$leg->id}/assign";
    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping))->put($url)->assertForbidden();
    Feature::for($property)->activate(Transportation::class, ['boat']);
    $this->actingAs($staff)->put($url)->assertNotFound();
});

test('road transfers can serve an hour-based day-use stay without changing its room times', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    $unit = ReservationUnit::factory()->for($property)->dayUse('2026-10-14')->create();
    $route = Transport::road($property);

    $leg = app(SetTransportLeg::class)($staff, $unit, new TransportLegData(TransportMode::Road, TransportDirection::In,
        TransportChargeType::Included, routeId: $route->id, time: '08:00'))->leg;

    expect($leg->pickup_time)->toBe('08:00:00');
    expect($unit->refresh()->arrival_time)->toBe('10:00:00');
});

test('a bulk leg change orders parts and rolls back when an invalid later part is submitted', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    $route = Transport::road($property);
    $url = "/p/{$property->code}/reservations/{$unit->reservation_id}/transport";
    $first = ['unit' => $unit->id, 'mode' => 'road', 'direction' => 'in', 'part' => 1, 'charge_type' => 'included',
        'transport_route_id' => $route->id, 'time' => '08:00'];
    $second = [...$first, 'part' => 2, 'time' => '10:00'];
    $this->actingAs($staff)->putJson($url, ['legs' => [$first, [...$second, 'part' => 3]]])
        ->assertUnprocessable()->assertJsonPath('error.code', 'previous_part_missing');
    expect(UnitTransportLeg::query()->exists())->toBeFalse();

    $this->put($url, ['legs' => [$second, $first]])->assertSessionHasNoErrors();
    expect(UnitTransportLeg::query()->orderBy('part')->pluck('pickup_time')->all())->toBe(['08:00:00', '10:00:00']);

    $clear = ['unit' => $unit->id, 'mode' => 'road', 'direction' => 'in', 'charge_type' => null];
    $this->put($url, ['legs' => [[...$clear, 'part' => 1], [...$clear, 'part' => 2]]])->assertSessionHasNoErrors();
    expect(UnitTransportLeg::query()->exists())->toBeFalse();
});
