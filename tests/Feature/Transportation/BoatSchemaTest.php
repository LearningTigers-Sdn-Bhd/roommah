<?php

declare(strict_types=1);

use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\UnitTransportLeg;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('a departure cannot borrow a boat route from another property', function () {
    $departure = TransportDeparture::factory()->create();
    $foreign = Property::factory()->create();

    expect(fn () => DB::transaction(fn () => $departure->forceFill(['property_id' => $foreign->id])->save()))
        ->toThrow(QueryException::class, 'transport_departures_route_foreign');
});

test('a departure cannot override route capacity with zero seats', function () {
    $departure = TransportDeparture::factory()->create();

    expect(fn () => DB::transaction(fn () => $departure->update(['seats' => 0])))
        ->toThrow(QueryException::class, 'transport_departures_seats_check');
});

test('a sailing cannot roster crew from another property', function () {
    $run = TransportRun::factory()->create();
    $foreignCrew = TransportCrewMember::factory()->create();

    expect(fn () => DB::transaction(fn () => $run->crew()->attach($foreignCrew->id, ['property_id' => $run->property_id])))
        ->toThrow(QueryException::class, 'transport_run_crew_member_foreign');
});

test('a new scheduled boat leg must name a departure', function () {
    $departure = TransportDeparture::factory()->create();

    expect(fn () => DB::transaction(fn () => UnitTransportLeg::factory()->scheduled($departure)->create(['transport_departure_id' => null])))
        ->toThrow(QueryException::class, 'unit_transport_legs_departure_check');
});

test('a scheduled boat leg cannot be moved to another property’s sailing', function () {
    $departure = TransportDeparture::factory()->create();
    $foreignRun = TransportRun::factory()->create();
    $leg = UnitTransportLeg::factory()->scheduled($departure)->create();

    expect(fn () => DB::transaction(fn () => $leg->update(['transport_run_id' => $foreignRun->id])))
        ->toThrow(QueryException::class, 'unit_transport_legs_run_foreign');
});

test('removing a sailing leaves its scheduled leg on the same property and departure', function () {
    $departure = TransportDeparture::factory()->create();
    $run = TransportRun::factory()->forDeparture($departure)->create();
    $leg = UnitTransportLeg::factory()->scheduled($departure)->create(['transport_run_id' => $run->id]);

    $run->delete();

    $this->assertDatabaseHas('unit_transport_legs', [
        'id' => $leg->id,
        'property_id' => $departure->property_id,
        'transport_departure_id' => $departure->id,
        'transport_run_id' => null,
    ]);
});

test('road jobs can be stored but cannot be tied to a boat departure', function () {
    $departure = TransportDeparture::factory()->create();
    $job = TransportRun::factory()->job()->create(['property_id' => $departure->property_id, 'mode' => TransportMode::Road]);

    expect(fn () => DB::transaction(fn () => $job->update(['transport_departure_id' => $departure->id])))
        ->toThrow(QueryException::class, 'transport_runs_shape_check');
});
