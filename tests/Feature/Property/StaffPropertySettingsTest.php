<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PropertyTestHelper;

beforeEach(function () {
    Storage::fake('local');
    config()->set('media-library.disk_name', 'local');
});

test('all staff property settings routes enforce 404 for another property and 403 without settings.manage', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $frontDeskA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);

    $routes = [
        ['GET', route('property.settings.profile', $propertyB), []],
        ['PUT', route('property.settings.profile.update', $propertyB), ['name' => 'X']],
        ['GET', route('property.settings.business', $propertyB), []],
        ['PUT', route('property.settings.business.update', $propertyB), ['licences' => []]],
        ['GET', route('property.settings.general', $propertyB), []],
        ['PUT', route('property.settings.general.update', $propertyB), ['auto_assign_rooms' => false]],
        ['GET', route('property.settings.age-groups', $propertyB), []],
        ['PUT', route('property.settings.age-groups.update', $propertyB), ['groups' => []]],
        ['GET', route('property.settings.photos.index', $propertyB), []],
    ];

    foreach ($routes as [$method, $url, $payload]) {
        $this->actingAs($ownerA)->call($method, $url, $payload)->assertNotFound();
    }

    $ownRoutes = [
        ['GET', route('property.settings.profile', $propertyA), []],
        ['PUT', route('property.settings.profile.update', $propertyA), ['name' => 'X']],
        ['GET', route('property.settings.business', $propertyA), []],
        ['PUT', route('property.settings.business.update', $propertyA), ['licences' => []]],
        ['GET', route('property.settings.general', $propertyA), []],
        ['PUT', route('property.settings.general.update', $propertyA), ['auto_assign_rooms' => false]],
        ['GET', route('property.settings.age-groups', $propertyA), []],
        ['PUT', route('property.settings.age-groups.update', $propertyA), ['groups' => []]],
        ['GET', route('property.settings.photos.index', $propertyA), []],
    ];

    foreach ($ownRoutes as [$method, $url, $payload]) {
        $this->actingAs($frontDeskA)->call($method, $url, $payload)->assertForbidden();
    }
});

test('staff with settings.manage can update profile, business, settings, age groups, logo and photos', function () {
    $property = PropertyTestHelper::createProperty(live: false);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($owner)
        ->put(route('property.settings.profile.update', $property), ['name' => 'Coral Bay'])
        ->assertRedirect(route('property.settings.profile', $property));

    $this->actingAs($owner)
        ->put(route('property.settings.business.update', $property), [
            'legal_name' => 'Coral Bay Sdn Bhd',
            'licences' => [
                ['issuer' => 'DBKK', 'number' => 'DB-10', 'expires_on' => null, 'show_on_documents' => true],
            ],
        ])
        ->assertRedirect(route('property.settings.business', $property));

    $this->actingAs($owner)
        ->put(route('property.settings.general.update', $property), [
            'currency' => 'SGD',
            'time_zone' => 'Asia/Singapore',
            'auto_assign_rooms' => false,
        ])
        ->assertRedirect(route('property.settings.general', $property));

    $this->actingAs($owner)
        ->put(route('property.settings.age-groups.update', $property), [
            'groups' => [
                ['label' => 'Toddler', 'max_age' => 4],
            ],
        ])
        ->assertRedirect(route('property.settings.age-groups', $property));

    $this->actingAs($owner)
        ->post(route('property.settings.logo.store', $property), [
            'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
        ])
        ->assertRedirect(route('property.settings.profile', $property));

    // Any active staff member can view the property logo.
    $this->actingAs($frontDesk)
        ->get(route('property.logo', $property))
        ->assertOk();

    $this->actingAs($owner)
        ->post(route('property.settings.photos.store', $property), [
            'photos' => [UploadedFile::fake()->image('lobby.jpg', 200, 200)],
        ])
        ->assertRedirect(route('property.settings.photos.index', $property));

    $photo = $property->refresh()->getMedia(Property::PHOTOS)->firstOrFail();

    $this->actingAs($owner)
        ->get(route('property.settings.photos.show', ['property' => $property->code, 'media' => $photo->id]))
        ->assertOk();

    $this->actingAs($owner)
        ->delete(route('property.settings.photos.destroy', ['property' => $property->code, 'media' => $photo->id]))
        ->assertRedirect(route('property.settings.photos.index', $property));

    expect($property->refresh()->getMedia(Property::PHOTOS))->toHaveCount(0);
});
