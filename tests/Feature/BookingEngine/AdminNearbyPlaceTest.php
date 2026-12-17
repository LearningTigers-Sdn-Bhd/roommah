<?php

declare(strict_types=1);

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Models\BookingEngine\NearbyPlace;
use App\Models\BookingEngine\PropertyNearbyPlace;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function placeInput(array $override = []): array
{
    return $override + ['name' => 'Gaya Street Market', 'latitude' => '5.9804', 'longitude' => '116.0735', 'google_maps_url' => 'https://maps.app.goo.gl/abc123'];
}

test('only platform admins see the nearby places, and writes need two-factor', function (): void {
    $place = NearbyPlace::factory()->create();

    $this->get(route('admin.nearby-places.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.nearby-places.index'))->assertNotFound();
    $this->actingAs(User::factory()->create())->putJson(route('admin.nearby-places.approve', $place))->assertNotFound();

    $noTwoFactor = User::factory()->admin()->create();
    $this->actingAs($noTwoFactor)->get(route('admin.nearby-places.index'))->assertOk();
    $this->actingAs($noTwoFactor)->postJson(route('admin.nearby-places.store'), placeInput())->assertForbidden();
    expect(NearbyPlace::query()->count())->toBe(1);
});

test('the list shows pending places first', function (): void {
    $approved = NearbyPlace::factory()->create();
    $pending = NearbyPlace::factory()->create(['status' => NearbyPlaceStatus::Pending]);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->get(route('admin.nearby-places.index'))
        ->assertInertia(fn (Assert $page) => $page->where('places.data.0.id', $pending->id)->where('places.data.1.id', $approved->id));
});

test('an admin adds a place once, and a pending twin becomes approved', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)->post(route('admin.nearby-places.store'), placeInput())->assertRedirect();
    $place = NearbyPlace::query()->firstOrFail();
    expect($place->status)->toBe(NearbyPlaceStatus::Approved);

    $this->actingAs($admin)->post(route('admin.nearby-places.store'), placeInput(['name' => 'gaya  street MARKET']))->assertRedirect();
    expect(NearbyPlace::query()->count())->toBe(1);

    $place->update(['status' => NearbyPlaceStatus::Pending]);
    $this->actingAs($admin)->post(route('admin.nearby-places.store'), placeInput())->assertRedirect();
    expect($place->refresh()->status)->toBe(NearbyPlaceStatus::Approved);
});

test('a place needs a name, a real spot and an https map link', function (): void {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->postJson(route('admin.nearby-places.store'), ['name' => '', 'latitude' => '99', 'longitude' => 'x', 'google_maps_url' => 'javascript:alert(1)'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'latitude', 'longitude', 'google_maps_url']);
    expect(NearbyPlace::query()->count())->toBe(0);
});

test('rejecting a place removes it from every property, and approving brings it back to the list', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $place = NearbyPlace::factory()->create();
    PropertyNearbyPlace::factory()->count(2)->create(['nearby_place_id' => $place->id]);

    $this->actingAs($admin)->put(route('admin.nearby-places.reject', $place))->assertRedirect();
    expect($place->refresh()->status)->toBe(NearbyPlaceStatus::Rejected)->and(PropertyNearbyPlace::query()->count())->toBe(0);

    $this->actingAs($admin)->put(route('admin.nearby-places.reject', $place))->assertRedirect();
    expect($place->refresh()->status)->toBe(NearbyPlaceStatus::Rejected);

    $this->actingAs($admin)->put(route('admin.nearby-places.approve', $place))->assertRedirect();
    expect($place->refresh()->status)->toBe(NearbyPlaceStatus::Approved);
});

test('an admin renames a place without changing its fingerprint', function (): void {
    $place = NearbyPlace::factory()->create();
    $fingerprint = $place->fingerprint;

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->put(route('admin.nearby-places.update', $place), ['name' => 'Better name'])->assertRedirect();

    expect($place->refresh()->name)->toBe('Better name')->and($place->fingerprint)->toBe($fingerprint);
});

test('the list searches literally, filters by status and counts before the filter', function (): void {
    NearbyPlace::factory()->create(['name' => 'Jetty 100% View']);
    NearbyPlace::factory()->create(['name' => 'Jetty Market', 'status' => NearbyPlaceStatus::Pending]);
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());

    $this->get(route('admin.nearby-places.index', ['status' => 'pending']))->assertInertia(fn (Assert $page) => $page
        ->has('places.data', 1)->where('counts.approved', 1)->where('counts.pending', 1));
    $this->get(route('admin.nearby-places.index', ['search' => '100%']))->assertInertia(fn (Assert $page) => $page
        ->has('places.data', 1)->where('places.per_page', 25)->missing('counts.pending'));
    $this->getJson(route('admin.nearby-places.index', ['status' => 'nope']))->assertUnprocessable();
});

test('an admin moves a place, which gets a new fingerprint unless another place holds that spot', function (): void {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());
    $this->post(route('admin.nearby-places.store'), placeInput())->assertRedirect();
    $this->post(route('admin.nearby-places.store'), placeInput(['latitude' => '1.0000']))->assertRedirect();
    [$first, $second] = NearbyPlace::query()->orderBy('id')->get()->all();

    $this->put(route('admin.nearby-places.update', $first), placeInput(['latitude' => '6.1000', 'google_maps_url' => 'https://maps.app.goo.gl/new']))->assertRedirect();
    expect($first->refresh()->google_maps_url)->toBe('https://maps.app.goo.gl/new')->and($first->fingerprint)->toContain('|6.1000|');

    $this->putJson(route('admin.nearby-places.update', $second), placeInput(['latitude' => '6.1000']))->assertStatus(422);
    $this->putJson(route('admin.nearby-places.update', $second), ['name' => 'X', 'latitude' => '99'])->assertUnprocessable();
});
