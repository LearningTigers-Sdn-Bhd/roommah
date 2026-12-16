<?php

declare(strict_types=1);

use App\Actions\FrontDesk\CancelUnit;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\Meals\SeedMealPeriods;
use App\Actions\Transportation\SetTransportLeg;
use App\Data\Transportation\TransportLegData;
use App\Enums\Rates\InclusionEnd;
use App\Enums\Rates\InclusionStart;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Features\Meals;
use App\Features\Transportation;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\AuditRace;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\MealsTestHelper;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper as Transport;

function scheduledBoat(TransportDeparture $departure): TransportLegData
{
    return new TransportLegData(TransportMode::Boat, TransportDirection::In, TransportChargeType::PerPerson, departureId: $departure->id);
}

test('two reservations racing for the last boat seat produce one booking and one refusal', function () {
    AuditRace::isolated(static function (): void {
        ['unit' => $first, 'property' => $property, 'staff' => $staff] = Transport::world();
        $first->forceFill(['adults' => 1])->save();
        $second = ReservationUnit::factory()->create(['property_id' => $property->id, 'arrival_date' => '2026-10-14', 'adults' => 1]);
        $departure = TransportDeparture::factory()->for($property)->create(['seats' => 1]);
        $ids = [$first->id, $second->id];
        $propertyId = $property->id;
        $departureId = $departure->id;
        $actorId = $staff->id;

        $results = AuditRace::run(static function (int $worker) use ($ids, $propertyId, $departureId, $actorId): string {
            $unit = ReservationUnit::query()->where('property_id', $propertyId)->findOrFail($ids[$worker]);
            app(SetTransportLeg::class)(User::query()->findOrFail($actorId), $unit, new TransportLegData(
                TransportMode::Boat, TransportDirection::In, TransportChargeType::PerPerson, departureId: $departureId,
            ));

            return 'booked';
        }, atTransaction: true);

        expect($results)->toEqualCanonicalizing(['booked', 'refused:boat_seats_full']);
        expect(UnitTransportLeg::query()->where('property_id', $propertyId)->where('transport_departure_id', $departureId)->count())->toBe(1);
    });
});

test('a departure inherits its route fare and cancellation frees the seats and removes the unposted fare', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-14', 'status' => 'open']);
    $fare = Transport::fare($property, 'Speedboat');
    $departure = TransportDeparture::factory()->for($property)->create(['seats' => 2]);
    $departure->route->forceFill(['per_person_charge_item_id' => $fare->id])->save();
    app(SetTransportLeg::class)($staff, $unit, scheduledBoat($departure));
    expect($unit->refresh()->arrival_time)->toBe('09:45:00');
    expect($unit->addOns()->sole()->unit_amount)->toBe('50.00');

    $result = app(CancelUnit::class)($staff, $unit, doNotCharge: true, reason: 'Guest requested cancellation');

    expect($result->isRefused())->toBeFalse();
    expect($unit->addOns()->exists())->toBeFalse();
    $newUnit = ReservationUnit::factory()->create(['property_id' => $property->id, 'arrival_date' => '2026-10-14', 'adults' => 2]);
    expect(app(SetTransportLeg::class)($staff, $newUnit, scheduledBoat($departure))->leg->reservation_unit_id)->toBe($newUnit->id);
});

test('the main sailing change updates times and a sailing with guests cannot be cancelled', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    $departure = TransportDeparture::factory()->for($property)->create();
    app(SetTransportLeg::class)($staff, $unit, scheduledBoat($departure));
    $path = "/p/{$property->code}/boats/departures/{$departure->id}/sailings/2026-10-14";

    $this->actingAs($staff)->post($path, ['leaves_at' => '10:00', 'arrives_at' => '10:45'])->assertSessionHasNoErrors();
    expect($unit->refresh()->arrival_time)->toBe('10:45:00');
    expect(UnitTransportLeg::query()->sole()->transport_run_id)->toBeNull();

    $this->postJson($path, ['cancelled' => true])->assertUnprocessable()->assertJsonPath('error.code', 'sailing_has_guests');
    expect(TransportRun::query()->sole()->cancelled_at)->toBeNull();

    $this->delete($path)->assertSessionHasNoErrors();
    expect(TransportRun::query()->exists())->toBeFalse();
    expect($unit->refresh()->arrival_time)->toBe('09:45:00');
});

test('a departure at breakfast start is too early for breakfast only when boats are enabled', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit, 'plan' => $plan] = Transport::world();
    Feature::for($property)->activate(Meals::class);
    app(SeedMealPeriods::class)($property);
    $period = MealsTestHelper::period($property, 'Breakfast');
    MealsTestHelper::include($plan, $period, InclusionStart::DayAfterArrival, InclusionEnd::DepartureDay);
    $out = TransportDeparture::factory()->for($property)->out()->create(['leaves_at' => $period->starts_at, 'arrives_at' => '10:00:00']);
    app(SetTransportLeg::class)($staff, $unit, new TransportLegData(
        TransportMode::Boat, TransportDirection::Out, TransportChargeType::PerPerson, departureId: $out->id,
    ));
    $url = "/p/{$property->code}/reports/meal-counts?from=2026-10-16&to=2026-10-16";

    $this->actingAs($staff)->get($url)->assertInertia(fn (Assert $page) => $page->has('rows', 0));
    Feature::for($property)->deactivate(Transportation::class);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.guests', 2));
});

test('moving guests onto an extra boat keeps the original fare and follows the new sailing time', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = Transport::world();
    $fare = Transport::fare($property, 'Speedboat');
    $departure = TransportDeparture::factory()->for($property)->create(['charge_item_id' => $fare->id]);
    $leg = app(SetTransportLeg::class)($staff, $unit, scheduledBoat($departure))->leg;
    $originalFare = $leg->addOns()->sole()->id;
    $url = "/p/{$property->code}/boats";
    $this->actingAs($staff)->patch("{$url}/trips/{$leg->id}", ['ticked' => true])->assertSessionHasNoErrors();
    expect($leg->refresh()->ticked_by)->toBe($staff->id);
    $this->post("{$url}/runs", [
        'date' => '2026-10-14', 'kind' => 'guests', 'direction' => 'in', 'leaves_at' => '10:00', 'arrives_at' => '10:30',
    ])->assertSessionHasNoErrors();
    $run = TransportRun::query()->sole();
    $this->get(route('reservations.transport', [$property->code, $unit->reservation_id]))
        ->assertInertia(fn (Assert $page) => $page->where('sailings.0.id', $run->id)->where('sailings.0.date', '2026-10-14'));

    $leg = app(SetTransportLeg::class)($staff, $unit, new TransportLegData(
        TransportMode::Boat, TransportDirection::In, TransportChargeType::PerPerson, departureId: $departure->id, runId: $run->id,
    ))->leg;

    expect($leg->transport_run_id)->toBe($run->id)->and($leg->ticked_at)->toBeNull();
    expect($leg->addOns()->sole()->id)->toBe($originalFare);
    expect($unit->refresh()->arrival_time)->toBe('10:30:00');
});

test('boat jobs track completion without guest or sailing data', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    $url = "/p/{$property->code}/boats/runs";
    $job = ['date' => '2026-10-14', 'kind' => 'job', 'job_type' => 'diesel', 'leaves_at' => '11:00'];
    $this->actingAs($staff)->post($url, $job)->assertSessionHasNoErrors();
    $run = TransportRun::query()->sole();
    expect($run->direction)->toBeNull()->and($run->arrives_at)->toBeNull();

    $this->put("{$url}/{$run->id}", [...$job, 'done' => true])->assertSessionHasNoErrors();

    expect($run->refresh()->done_by)->toBe($staff->id)->and($run->done_at)->not->toBeNull();
});

test('a stay change rolls back if its new date has no seats, and uses that date time when space frees up', function () {
    $ctx = FrontDeskTestHelper::setupProperty('2026-10-14', autoAssign: false);
    $property = $ctx['property'];
    $staff = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(Transportation::class, ['boat']);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-10-14', '2026-10-16')['unit'];
    $other = ReservationUnit::factory()->for($property)->create(['arrival_date' => '2026-10-15', 'adults' => 2]);
    $departure = TransportDeparture::factory()->for($property)->create(['seats' => 2]);
    $leg = app(SetTransportLeg::class)($staff, $unit, scheduledBoat($departure))->leg;
    app(SetTransportLeg::class)($staff, $other, scheduledBoat($departure));
    TransportRun::factory()->forDeparture($departure)->create(['date' => '2026-10-15', 'leaves_at' => '10:00', 'arrives_at' => '10:30']);
    $arrival = CarbonImmutable::parse('2026-10-15');
    $end = CarbonImmutable::parse('2026-10-16');

    expect(fn () => app(ChangeUnitDates::class)($staff, $unit, $arrival, $end))->toThrow(ActionRefused::class, 'does not have enough seats');
    expect($unit->refresh()->arrival_date->toDateString())->toBe('2026-10-14');
    expect($unit->nights()->count())->toBe(2);
    expect($leg->refresh()->transport_run_id)->toBeNull();

    $other->forceFill(['status' => UnitStatus::Cancelled])->save();
    $result = app(ChangeUnitDates::class)($staff, $unit, $arrival, $end);
    expect($result->isRefused())->toBeFalse();
    expect($unit->refresh()->arrival_date->toDateString())->toBe('2026-10-15')->and($unit->arrival_time)->toBe('10:30:00');
});
