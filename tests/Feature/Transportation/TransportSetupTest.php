<?php

declare(strict_types=1);

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportVehicle;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper;

function settingsUrl(string $code, string $path): string
{
    return "/p/{$code}/settings/transportation/{$path}";
}

test('with no mode on every Transportation route answers 404', function () {
    ['property' => $property, 'staff' => $staff, 'unit' => $unit] = TransportationTestHelper::world(modes: []);

    foreach (['routes', 'fares', 'vehicles', 'crew'] as $tab) {
        $this->actingAs($staff)->get(settingsUrl($property->code, $tab))->assertNotFound();
    }

    $this->get("/p/{$property->code}/reservations/{$unit->reservation_id}/transport")->assertNotFound();
    expect(TransportRoute::query()->count())->toBe(0);
});

test('a platform admin picks the modes of one property and an empty list turns it off', function () {
    ['property' => $property] = TransportationTestHelper::world(modes: []);
    $other = TransportationTestHelper::world(modes: [])['property'];
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $url = "/admin/properties/{$property->code}/transportation/feature";

    $this->actingAs($admin)->post($url, ['modes' => ['boat']]);
    expect(Transportation::modes($property))->toBe([TransportMode::Boat])
        ->and(Transportation::modes($other))->toBe([]);

    $this->post($url, ['modes' => []]);
    expect(Transportation::modes($property))->toBe([])
        ->and(Feature::for($property)->active(Transportation::class))->toBeFalse();

    $this->post($url, ['modes' => ['plane']])->assertSessionHasErrors('modes.0');
});

test('a mode that is off answers 404 on its own vehicles and routes, and its rows are not listed', function () {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world(modes: [TransportMode::Road]);
    $boat = TransportVehicle::factory()->boat()->create(['property_id' => $property->id]);
    $boatRoute = TransportRoute::factory()->create(['property_id' => $property->id, 'mode' => TransportMode::Boat]);
    TransportVehicle::factory()->create(['property_id' => $property->id, 'name' => 'Van 1']);

    $this->actingAs($staff)->get(settingsUrl($property->code, 'vehicles'))
        ->assertInertia(fn (Assert $page) => $page->has('vehicles', 1)->where('vehicles.0.name', 'Van 1'));

    $this->post(settingsUrl($property->code, 'vehicles'), ['mode' => 'boat', 'name' => 'MV One'])->assertSessionHasErrors('mode');
    $this->put(settingsUrl($property->code, "vehicles/{$boat->id}"), ['name' => 'MV One'])->assertNotFound();
    $this->get(settingsUrl($property->code, "routes/{$boatRoute->id}"))->assertNotFound();
    expect(TransportVehicle::query()->whereBelongsTo($property)->count())->toBe(2)
        ->and($boat->refresh()->name)->not->toBe('MV One');
});

test('settings need the settings permission and another property is a 404', function () {
    ['property' => $property] = TransportationTestHelper::world();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    ['staff' => $outsider] = TransportationTestHelper::world();

    $this->actingAs($frontDesk)->get(settingsUrl($property->code, 'routes'))->assertForbidden();
    $this->actingAs($outsider)->get(settingsUrl($property->code, 'routes'))->assertNotFound();
});

test('vehicles keep their mode, are unique per mode and may share a name across modes', function () {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world();
    $this->actingAs($staff);

    $this->post(settingsUrl($property->code, 'vehicles'), ['mode' => 'road', 'name' => 'Sand Bay', 'registration' => 'SA 1234 B', 'seats' => 10])->assertSessionHasNoErrors();
    $this->post(settingsUrl($property->code, 'vehicles'), ['mode' => 'boat', 'name' => 'sand bay'])->assertSessionHasNoErrors();
    $this->post(settingsUrl($property->code, 'vehicles'), ['mode' => 'road', 'name' => 'SAND BAY'])->assertSessionHasErrors('name');

    $van = TransportVehicle::query()->where('mode', 'road')->sole();
    $this->put(settingsUrl($property->code, "vehicles/{$van->id}"), ['mode' => 'boat', 'name' => 'Van 1', 'seats' => 8, 'active' => false])->assertSessionHasNoErrors();

    expect($van->refresh()->mode)->toBe(TransportMode::Road)
        ->and($van->name)->toBe('Van 1')
        ->and($van->active)->toBeFalse();
});

test('a vehicle of another property is a 404', function () {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world();
    $foreign = TransportVehicle::factory()->create();

    $this->actingAs($staff)->put(settingsUrl($property->code, "vehicles/{$foreign->id}"), ['name' => 'Taken'])->assertNotFound();
    expect($foreign->refresh()->name)->not->toBe('Taken');
});

test('crew phones are stored in E.164 and names are unique ignoring case', function () {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world();
    $this->actingAs($staff);

    $this->post(settingsUrl($property->code, 'crew'), ['name' => 'Din', 'phone' => '012-345 6789', 'works_for' => ' Kina Tours '])->assertSessionHasNoErrors();
    $this->post(settingsUrl($property->code, 'crew'), ['name' => 'din'])->assertSessionHasErrors('name');
    $this->post(settingsUrl($property->code, 'crew'), ['name' => 'Bad', 'phone' => 'call me'])->assertSessionHasErrors('phone');

    $din = TransportCrewMember::query()->sole();
    expect($din->phone)->toBe('+60123456789')->and($din->works_for)->toBe('Kina Tours');
});

test('a deleted crew member leaves the list and frees the name', function () {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world();
    $din = TransportCrewMember::factory()->create(['property_id' => $property->id, 'name' => 'Din']);

    $this->actingAs($staff)->delete(settingsUrl($property->code, "crew/{$din->id}"))->assertRedirect();
    $this->post(settingsUrl($property->code, 'crew'), ['name' => 'Din'])->assertSessionHasNoErrors();

    expect(TransportCrewMember::query()->whereBelongsTo($property)->count())->toBe(1)
        ->and(TransportCrewMember::withTrashed()->whereBelongsTo($property)->count())->toBe(2);
});

test('a route takes only available fares of its unit and keeps one it already has', function () {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world();
    $perGuest = TransportationTestHelper::fare($property, 'Airport van');
    TransportVehicle::factory()->create(['property_id' => $property->id, 'name' => 'Airport shuttle']);
    $this->actingAs($staff)->get(settingsUrl($property->code, 'routes'))
        ->assertInertia(fn (Assert $page) => $page->where('vehicles.0.name', 'Airport shuttle'));
    $this->get(settingsUrl($property->code, 'fares'))
        ->assertInertia(fn (Assert $page) => $page->where('fares.0.code', $perGuest->transactionCode->code)->has('fares.0.taxIds')->has('fares.0.childPrices')->has('taxOptions')->has('ageGroups'));
    $once = TransportationTestHelper::fare($property, 'Charter Boat', ChargingUnit::PerItem, '450.00');
    $this->actingAs($staff);

    $this->post(settingsUrl($property->code, 'routes'), ['mode' => 'road', 'name' => 'Airport to Resort', 'place' => 'Airport', 'per_person_charge_item_id' => $once->id])
        ->assertSessionHasErrors('per_person_charge_item_id');
    $this->post(settingsUrl($property->code, 'routes'), ['mode' => 'road', 'name' => 'Airport to Resort', 'place' => 'Airport', 'minutes' => 40, 'per_person_charge_item_id' => $perGuest->id, 'private_charge_item_id' => $once->id])
        ->assertSessionHasNoErrors();

    $route = TransportRoute::query()->sole();
    $perGuest->forceFill(['default_amount' => null, 'allow_override' => true])->save();

    $this->put(settingsUrl($property->code, "routes/{$route->id}"), ['name' => 'Airport to Resort', 'place' => 'Airport', 'per_person_charge_item_id' => $perGuest->id, 'private_charge_item_id' => $once->id])
        ->assertSessionHasNoErrors();
    expect($route->refresh()->per_person_charge_item_id)->toBe($perGuest->id);
});

test('a fare or vehicle of another property is refused on a route', function () {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world();
    $foreignFare = TransportationTestHelper::fare(TransportationTestHelper::world()['property'], 'Foreign');
    $foreignVehicle = TransportVehicle::factory()->create();

    $this->actingAs($staff)->post(settingsUrl($property->code, 'routes'), ['mode' => 'road', 'name' => 'Route', 'place' => 'Place', 'per_person_charge_item_id' => $foreignFare->id])
        ->assertSessionHasErrors('per_person_charge_item_id');
    $this->post(settingsUrl($property->code, 'routes'), ['mode' => 'road', 'name' => 'Route', 'place' => 'Place', 'default_vehicle_id' => $foreignVehicle->id])
        ->assertSessionHasErrors('default_vehicle_id');
    expect(TransportRoute::query()->count())->toBe(0);
});

test('the database keeps a route inside its property and a leg inside its stay', function () {
    ['property' => $property, 'unit' => $unit] = TransportationTestHelper::world();
    $foreign = TransportationTestHelper::world()['property'];
    $foreignFare = TransportationTestHelper::fare($foreign, 'Foreign');
    $foreignRoute = TransportationTestHelper::road($foreign);

    expect(fn () => DB::transaction(fn () => TransportRoute::factory()->create(['property_id' => $property->id, 'per_person_charge_item_id' => $foreignFare->id])))
        ->toThrow(QueryException::class, 'transport_routes_per_person_foreign');
    expect(fn () => DB::transaction(fn () => DB::table('unit_transport_legs')->insert([
        'property_id' => $foreign->id, 'reservation_unit_id' => $unit->id, 'mode' => 'road', 'direction' => 'in',
        'part' => 1, 'charge_type' => 'included', 'transport_route_id' => $foreignRoute->id, 'pickup_time' => '08:00',
        'created_at' => now(), 'updated_at' => now(),
    ])))->toThrow(QueryException::class, 'unit_transport_legs_unit_foreign');
});

test('a route can be switched off and deleted, and its name is reusable', function () {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world();
    $route = TransportationTestHelper::road($property);
    $this->actingAs($staff);

    $this->put(settingsUrl($property->code, "routes/{$route->id}/available"), ['active' => false])->assertRedirect();
    expect($route->refresh()->active)->toBeFalse();

    $this->delete(settingsUrl($property->code, "routes/{$route->id}"))->assertRedirect();
    $this->post(settingsUrl($property->code, 'routes'), ['mode' => 'road', 'name' => $route->name, 'place' => 'Anywhere'])->assertSessionHasNoErrors();

    expect(TransportRoute::query()->count())->toBe(1)->and(TransportRoute::withTrashed()->count())->toBe(2);
});
