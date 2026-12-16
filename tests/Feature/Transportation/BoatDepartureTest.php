<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper as Transport;

test('a boat schedule saves departures by direction and displays them in time order', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    $route = TransportRoute::factory()->boat()->for($property)->create();
    $url = "/p/{$property->code}/settings/transportation/routes/{$route->id}/departures";
    $payload = ['direction' => 'in', 'leaves_at' => '09:00', 'arrives_at' => '09:45', 'active' => true];

    $this->actingAs($staff)->post($url, $payload)->assertSessionHasNoErrors();
    $this->postJson($url, $payload)->assertUnprocessable()->assertJsonPath('error.code', 'departure_time_taken');
    $this->post($url, [...$payload, 'direction' => 'out'])->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->has('crew')->has('vehicles')->has('departures', 2)
        ->where('departures.0.direction', 'in')->where('departures.1.direction', 'out'));
});

test('a timetable cannot be edited using a different route or property and requires settings permission', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    $route = TransportRoute::factory()->boat()->for($property)->create();
    $otherDeparture = TransportDeparture::factory()->for($property)->create();
    $foreign = TransportDeparture::factory()->create();
    $road = TransportRoute::factory()->for($property)->create();
    $url = "/p/{$property->code}/settings/transportation/routes/{$route->id}/departures";

    $this->actingAs($staff)->put("{$url}/{$otherDeparture->id}")->assertNotFound();
    $this->put("{$url}/{$foreign->id}")->assertNotFound();
    $this->get("/p/{$property->code}/settings/transportation/routes/{$road->id}/departures")->assertNotFound();
    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk))->post($url)->assertForbidden();
});
