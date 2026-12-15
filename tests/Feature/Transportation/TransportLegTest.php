<?php

declare(strict_types=1);

use App\Actions\Reservations\ChangeUnitParty;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Transportation\UnitTransportLeg;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper as Transport;

function transportLegUrl(array $world): string
{
    return "/p/{$world['property']->code}/reservations/{$world['unit']->reservation_id}/units/{$world['unit']->id}/transport/road/in";
}

test('editing a leg note keeps its original fare even after the catalogue price changes', function () {
    $world = Transport::world();
    $fare = Transport::fare($world['property'], 'Airport van');
    $route = Transport::road($world['property'], $fare);
    $url = transportLegUrl($world);
    $payload = ['charge_type' => 'per_person', 'transport_route_id' => $route->id, 'time' => '08:30'];

    $this->actingAs($world['staff'])->put($url, $payload)->assertSessionHasNoErrors();
    $line = $world['unit']->addOns()->sole();
    expect($line->quantity)->toBe(2)->and($line->unit_amount)->toBe('50.00');
    $fare->forceFill(['default_amount' => '70.00'])->save();

    $this->put($url, [...$payload, 'note' => 'Meet outside'])->assertSessionHasNoErrors();

    expect($world['unit']->addOns()->sole()->id)->toBe($line->id)
        ->and($line->refresh()->unit_amount)->toBe('50.00')
        ->and(UnitTransportLeg::query()->sole()->note)->toBe('Meet outside');

    $this->delete($url)->assertSessionHasNoErrors();
    expect($world['unit']->addOns()->exists())->toBeFalse()
        ->and(UnitTransportLeg::query()->exists())->toBeFalse();
});

test('the transport tab lists road in before boat in and boat out before road out', function () {
    $world = Transport::world();
    $this->actingAs($world['staff'])->get("/p/{$world['property']->code}/reservations/{$world['unit']->reservation_id}/transport")
        ->assertInertia(fn (Assert $page) => $page->component('reservations/transport')->has('rows', 4)
            ->where('rows.0.mode', 'road')->where('rows.0.direction', 'in')
            ->where('rows.1.mode', 'boat')->where('rows.1.direction', 'in')
            ->where('rows.2.mode', 'boat')->where('rows.2.direction', 'out')
            ->where('rows.3.mode', 'road')->where('rows.3.direction', 'out'));
});

test('a private road fare is charged once and another property cannot add its route', function () {
    $world = Transport::world();
    $fare = Transport::fare($world['property'], 'Private van', ChargingUnit::PerItem, '140.00');
    $route = Transport::road($world['property'], private: $fare);
    $foreign = Transport::road(Transport::world()['property']);
    $url = transportLegUrl($world);
    $payload = ['charge_type' => 'private', 'time' => '08:30'];

    $this->actingAs($world['staff'])->putJson($url, [...$payload, 'transport_route_id' => $foreign->id])
        ->assertUnprocessable()->assertJsonValidationErrors('transport_route_id');
    expect($world['unit']->addOns()->exists())->toBeFalse();

    $this->put($url, [...$payload, 'transport_route_id' => $route->id])->assertSessionHasNoErrors();
    $addOn = $world['unit']->addOns()->sole();
    expect($addOn->quantity)->toBe(1)->and($addOn->unit_amount)->toBe('140.00');
});

test('a leg write needs reservation permission and becomes a 404 when its mode is disabled', function () {
    $world = Transport::world();
    $viewer = PropertyTestHelper::addStaff($world['property'], DefaultRoleEnum::Housekeeping);
    $url = transportLegUrl($world);
    $this->actingAs($viewer)->put($url)->assertForbidden();

    Feature::for($world['property'])->activate(Transportation::class, [TransportMode::Boat->value]);
    $this->actingAs($world['staff'])->put($url)->assertNotFound();
    $this->delete($url)->assertNotFound();
    expect(UnitTransportLeg::query()->exists())->toBeFalse();
});

test('a party change leaves existing fares alone when Transportation is disabled', function () {
    $world = Transport::world();
    $fare = Transport::fare($world['property'], 'Airport van');
    $route = Transport::road($world['property'], $fare);
    $this->actingAs($world['staff'])->put(transportLegUrl($world), [
        'charge_type' => 'per_person', 'transport_route_id' => $route->id, 'time' => '08:30',
    ])->assertSessionHasNoErrors();
    $addOn = $world['unit']->addOns()->sole();
    Feature::for($world['property'])->deactivate(Transportation::class);

    $changed = app(ChangeUnitParty::class)($world['staff'], $world['unit'], 1, [], fromChannel: true);

    expect($changed->adults)->toBe(1);
    expect($changed->addOns()->sole()->id)->toBe($addOn->id)->and($addOn->refresh()->quantity)->toBe(2);
});

test('an enabled per-person fare follows a party change', function () {
    $world = Transport::world();
    $fare = Transport::fare($world['property'], 'Airport van');
    $route = Transport::road($world['property'], $fare);
    $this->actingAs($world['staff'])->put(transportLegUrl($world), [
        'charge_type' => 'per_person', 'transport_route_id' => $route->id, 'time' => '08:30',
    ])->assertSessionHasNoErrors();

    $changed = app(ChangeUnitParty::class)($world['staff'], $world['unit'], 1, [], fromChannel: true);

    expect($changed->adults)->toBe(1);
    expect($changed->addOns()->sole()->quantity)->toBe(1);
});

test('the transport tab includes reservation reference, units, property-scoped routes, and checks access', function () {
    $world = Transport::world();
    $roadRoute = Transport::road($world['property']);
    $foreignRoute = Transport::road(Transport::world()['property']);
    $viewer = PropertyTestHelper::addStaff($world['property'], DefaultRoleEnum::Housekeeping);
    $foreignReservation = Transport::world()['unit']->reservation;

    $this->actingAs($viewer)
        ->get(route('reservations.transport', [$world['property'], $world['unit']->reservation]))
        ->assertForbidden();

    $this->actingAs($world['staff'])
        ->get(route('reservations.transport', [$world['property'], $foreignReservation]))
        ->assertNotFound();

    $this->actingAs($world['staff'])
        ->get(route('reservations.transport', [$world['property'], $world['unit']->reservation]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reservations/transport')
            ->where('reference', $world['unit']->reservation->reference)
            ->where('units.0.id', $world['unit']->id)
            ->where('routes', fn ($routes) => $routes->contains('id', $roadRoute->id) && ! $routes->contains('id', $foreignRoute->id)));
});
