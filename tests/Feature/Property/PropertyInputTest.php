<?php

declare(strict_types=1);

use App\Actions\Property\UploadPropertyPhotos;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Property\SettingsLock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PropertyTestHelper;

test('made-up currencies and countries are refused', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    foreach (['ZZZ', 'XXX', 'XAU', 'KWD'] as $currency) {
        $this->actingAs($owner)
            ->putJson(route('property.settings.general.update', $property), ['currency' => $currency])
            ->assertJsonValidationErrors('currency');
    }

    $this->actingAs($owner)
        ->putJson(route('property.settings.profile.update', $property), ['name' => 'Hotel', 'country_code' => 'ZZ'])
        ->assertJsonValidationErrors('country_code');

    $this->actingAs($owner)->put(route('property.settings.general.update', $property), ['currency' => 'sgd'])->assertRedirect();
    $this->actingAs($owner)->put(route('property.settings.profile.update', $property), ['name' => 'Hotel', 'country_code' => 'sg'])->assertRedirect();

    expect($property->refresh()->country_code)->toBe('SG')
        ->and($property->settings()->value('currency'))->toBe('SGD');
});

test('bad search and repeated age group names are validation errors', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/admin/properties?search[]=x')
        ->assertJsonValidationErrors('search');

    $property = PropertyTestHelper::createProperty();
    $this->actingAs(PropertyTestHelper::addStaff($property))
        ->putJson(route('property.settings.age-groups.update', $property), [
            'groups' => [['label' => 'Kid', 'max_age' => 3], ['label' => 'kid', 'max_age' => 9]],
        ])
        ->assertJsonValidationErrors('groups.0.label');
});

test('a suspended property that was live keeps its settings locked', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $property->forceFill(['status' => 'suspended', 'suspended_from_status' => 'live'])->save();

    expect(app(SettingsLock::class)->locksCoreSettings($property->refresh()))->toBeTrue();
});

test('staff cannot open a photo of another property through their own', function () {
    Storage::fake('local');
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $file = fn (): array => [UploadedFile::fake()->image('one.jpg', 50, 50)];
    app(UploadPropertyPhotos::class)($owner, $property, $file());
    app(UploadPropertyPhotos::class)($owner, $other, $file());

    $own = $property->getFirstMedia(Property::PHOTOS)?->id;
    $foreign = $other->getFirstMedia(Property::PHOTOS)?->id;

    $this->actingAs($owner)->get(route('property.settings.photos.show', [$property, $own]))->assertOk();
    $this->actingAs($owner)->get(route('property.settings.photos.show', [$property, $foreign]))->assertNotFound();
});
