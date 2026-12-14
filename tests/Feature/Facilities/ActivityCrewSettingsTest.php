<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Facilities;
use App\Models\Facilities\FacilityBoat;
use App\Models\Facilities\FacilityGuide;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

test('crew settings save only validated fields and preserve availability when omitted', function (string $resource, string $model, string $field, mixed $input, mixed $value) {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $other = Property::factory()->create();
    $model::factory()->for($other)->create(['name' => 'River Crew']);
    $route = 'settings.activities.'.$resource;
    $index = route($route.'.index', $property);
    $store = route($route.'.store', $property);
    $this->actingAs(PropertyTestHelper::addStaff($property));

    $this->post($store, ['name' => ' River Crew ', $field => $input, 'property_id' => $other->id])
        ->assertRedirect($index)->assertSessionHasNoErrors();
    $record = $model::query()->where('property_id', $property->id)->sole();
    expect($record->name)->toBe('River Crew')->and($record->{$field})->toBe($value)->and($record->active)->toBeTrue();

    $update = route($route.'.update', [$property, $record]);
    $this->put($update, ['name' => 'River Crew', $field => $input, 'active' => false])
        ->assertRedirect($index)->assertInertiaFlash('toast.message', 'River Crew is unavailable.');
    $this->put($update, ['name' => 'River Crew', $field => ''])->assertSessionHasNoErrors();

    $this->get($index)->assertInertia(fn (Assert $page) => $page
        ->component('settings/activities/'.$resource)
        ->where($resource, [['id' => $record->id, 'name' => 'River Crew', $field => null, 'active' => false]]));
})->with([
    'guide' => ['guides', FacilityGuide::class, 'phone', ' +60111222333 ', '+60111222333'],
    'boat' => ['boats', FacilityBoat::class, 'seats', '8', 8],
]);

test('crew settings reject duplicate names and malformed input', function (string $resource, string $label, string $model, string $field, mixed $invalid) {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $model::factory()->for($property)->create(['name' => 'River Crew']);
    $store = route('settings.activities.'.$resource.'.store', $property);
    $this->actingAs(PropertyTestHelper::addStaff($property));

    $this->post($store, ['name' => 'river CREW'])->assertSessionHasErrors(['name' => "Another {$label} already uses this name."]);
    $this->post($store, ['name' => ['Broken'], $field => $invalid, 'active' => 'broken'])->assertSessionHasErrors(['name', $field, 'active']);

    expect($model::query()->where('property_id', $property->id)->count())->toBe(1);
})->with([
    'guide' => ['guides', 'guide', FacilityGuide::class, 'phone', ['+60111222333']],
    'boat' => ['boats', 'boat', FacilityBoat::class, 'seats', '0'],
]);

test('archived crew disappear from settings, retain their identity and free their name', function (string $resource, string $model, string $event) {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $record = $model::factory()->for($property)->create(['name' => 'River Crew', 'active' => true]);
    $route = 'settings.activities.'.$resource;
    $index = route($route.'.index', $property);

    $this->actingAs(PropertyTestHelper::addStaff($property))->delete(route($route.'.destroy', [$property, $record]))
        ->assertRedirect($index)->assertInertiaFlash('toast.message', 'River Crew deleted.');
    $this->assertSoftDeleted($record);
    expect($model::withTrashed()->findOrFail($record->id))->name->toBe('River Crew')->active->toBeFalse();

    $this->get($index)->assertInertia(fn (Assert $page) => $page->has($resource, 0));
    $this->post(route($route.'.store', $property), ['name' => 'river crew'])->assertSessionHasNoErrors();
    expect($model::query()->where('property_id', $property->id)->sole()->id)->not->toBe($record->id);
    expect(Activity::query()->where('property_id', $property->id)->where('event', $event)->sole()->subject_id)->toBe($record->id);
})->with([
    'guide' => ['guides', FacilityGuide::class, 'facility_guide.deleted'],
    'boat' => ['boats', FacilityBoat::class, 'facility_boat.deleted'],
]);

test('crew settings hide other properties and refuse writes without permission or feature access', function (string $resource, string $model) {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $owner = PropertyTestHelper::addStaff($property);
    $foreign = $model::factory()->create();
    $record = $model::factory()->for($property)->create();
    $route = 'settings.activities.'.$resource;
    $this->actingAs($owner);

    $this->put(route($route.'.update', [$property, $foreign]), ['name' => 'Taken'])->assertNotFound();
    $this->delete(route($route.'.destroy', [$property, $foreign]))->assertNotFound();
    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk))
        ->delete(route($route.'.destroy', [$property, $record]))->assertForbidden();

    Feature::for($property)->deactivate(Facilities::class);
    $this->actingAs($owner)->get(route($route.'.index', $property))->assertNotFound();
    expect($foreign->refresh())->name->not->toBe('Taken')->deleted_at->toBeNull();
    expect($record->refresh()->deleted_at)->toBeNull();
})->with([
    'guide' => ['guides', FacilityGuide::class],
    'boat' => ['boats', FacilityBoat::class],
]);
