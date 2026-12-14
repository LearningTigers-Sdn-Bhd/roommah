<?php

declare(strict_types=1);

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Facilities\FacilityKind;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Facilities;
use App\Models\Facilities\Facility;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

function facilitySetupInput(array $overrides = []): array
{
    return [...['name' => 'River safari', 'booked_by' => 'person', 'capacity' => 8, 'rate_basis' => 'each',
        'default_amount' => '60.01', 'private_amount' => '480.01', 'needs_guide' => true, 'needs_boat' => true], ...$overrides];
}

test('activities and facilities have separate settings and an activity owns its catalogue charge', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $staff = PropertyTestHelper::addStaff($property);
    $url = "/p/{$property->code}/settings";
    $this->actingAs($staff)->post("{$url}/activities", facilitySetupInput())->assertSessionHasNoErrors();
    $facility = Facility::query()->sole();

    expect($facility->kind)->toBe(FacilityKind::Activity)->and($facility->needs_boat)->toBeTrue();
    expect($facility->chargeItem->transactionCode->category)->toBe(TransactionCategory::Facility);
    expect($facility->chargeItem->charging_unit)->toBe(ChargingUnit::PerItem);
    expect($facility->chargeItem->default_amount)->toBe('60.01');
    expect($facility->chargeItem->auto_add)->toBeFalse();
    $this->get("{$url}/activities")->assertInertia(fn (Assert $page) => $page->has('facilities', 1)->where('facilities.0.name', 'River safari'));
    $this->get("{$url}/facilities")->assertInertia(fn (Assert $page) => $page->has('facilities', 0));
    $this->get("{$url}/facilities/{$facility->id}")->assertNotFound();
    $this->put("{$url}/charge-items/{$facility->charge_item_id}", [])->assertNotFound();
    $this->get("{$url}/charge-items")->assertInertia(fn (Assert $page) => $page
        ->where('items', fn ($items): bool => ! collect($items)->pluck('id')->contains($facility->charge_item_id)));
});

test('charge by hand keeps the same charge item and taxes and availability changes atomically', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $staff = PropertyTestHelper::addStaff($property);
    $tax = $property->taxes()->firstOrFail();
    $url = "/p/{$property->code}/settings/activities";
    $this->actingAs($staff)->post($url, facilitySetupInput(['tax_ids' => [$tax->id]]))->assertSessionHasNoErrors();
    $facility = Facility::query()->sole();
    $item = $facility->chargeItem;

    $this->put("{$url}/{$facility->id}", facilitySetupInput(['charge_by_hand' => true]))->assertSessionHasNoErrors();
    $this->patch("{$url}/{$facility->id}/active", ['active' => false])->assertSessionHasNoErrors();

    expect($facility->refresh()->active)->toBeFalse()->and($facility->charge_item_id)->toBe($item->id);
    expect($item->refresh()->default_amount)->toBeNull()->and($item->active)->toBeFalse();
    expect($item->taxes()->sole()->id)->toBe($tax->id);
    expect($item->transactionCode->code)->toBe('RIVER_SAFARI');
});

test('facility settings need an enabled feature, permission and local route binding', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $staff = PropertyTestHelper::addStaff($property);
    $url = "/p/{$property->code}/settings/facilities";
    $this->actingAs($staff)->get($url)->assertNotFound();
    $this->post($url, facilitySetupInput())->assertNotFound();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $this->actingAs($admin)->post("/admin/properties/{$property->code}/facilities/feature", ['active' => true])->assertRedirect();
    $other = Facility::factory()->create();
    $this->actingAs($staff)->get("{$url}/{$other->id}")->assertNotFound();
    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk))->get($url)->assertForbidden();
    expect(Feature::for($property)->active(Facilities::class))->toBeTrue();
});

test('a facility move preserves configuration but brings it to the end of the new list', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $staff = PropertyTestHelper::addStaff($property);
    $url = "/p/{$property->code}/settings";
    $this->actingAs($staff)->post("{$url}/activities", facilitySetupInput())->assertSessionHasNoErrors();
    $activity = Facility::query()->sole();
    $this->post("{$url}/facilities", facilitySetupInput(['name' => 'Hall', 'booked_by' => 'item', 'private_amount' => null]))->assertSessionHasNoErrors();

    $this->patch("{$url}/activities/{$activity->id}/kind", ['kind' => 'facility'])->assertRedirect("{$url}/facilities/{$activity->id}");

    expect($activity->refresh()->kind)->toBe(FacilityKind::Facility)->and($activity->needs_guide)->toBeTrue();
    $this->get("{$url}/facilities")->assertInertia(fn (Assert $page) => $page->has('facilities', 2)
        ->where('facilities.0.name', 'Hall')->where('facilities.1.name', 'River safari'));
});

test('reordering one kind keeps the other kind in place and rejects a stale list', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $staff = PropertyTestHelper::addStaff($property);
    $first = Facility::factory()->for($property)->create(['kind' => FacilityKind::Activity, 'position' => 1]);
    $hall = Facility::factory()->for($property)->create(['kind' => FacilityKind::Facility, 'position' => 2]);
    $last = Facility::factory()->for($property)->create(['kind' => FacilityKind::Activity, 'position' => 3]);
    $url = "/p/{$property->code}/settings/activities/order";

    $this->actingAs($staff)->putJson($url, ['ids' => [$last->id, $hall->id]])
        ->assertUnprocessable()->assertJsonPath('error.code', 'facility_order_changed');
    $this->put($url, ['ids' => [$last->id, $first->id]])->assertSessionHasNoErrors();

    expect(Facility::query()->where('property_id', $property->id)->ordered()->pluck('id')->all())->toBe([$last->id, $hall->id, $first->id]);
});
