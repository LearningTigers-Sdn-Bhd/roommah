<?php

declare(strict_types=1);

use App\Actions\Property\RemovePropertyLogo;
use App\Actions\Property\RemovePropertyPhoto;
use App\Actions\Property\ReorderPropertyPhotos;
use App\Actions\Property\UploadPropertyLogo;
use App\Actions\Property\UploadPropertyPhotos;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config()->set('media-library.disk_name', 'local');
});

test('logo upload validates real image content, refuses SVG and spoofed files, and stores privately', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();

    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    expect(fn () => app(UploadPropertyLogo::class)($admin, $property, $svg))
        ->toThrow(ActionRefused::class);

    $spoofedSvg = UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    expect(fn () => app(UploadPropertyLogo::class)($admin, $property, $spoofedSvg))
        ->toThrow(ActionRefused::class);

    $validPng = UploadedFile::fake()->image('brand.png', 100, 100);
    $media = app(UploadPropertyLogo::class)($admin, $property, $validPng);

    expect($media->disk)->toBe('local')
        ->and($media->file_name)->not->toBe('brand.png')
        ->and($media->file_name)->toEndWith('.png');

    $this->actingAs($admin)
        ->get(route('admin.properties.logo', $property))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $nonAdmin = User::factory()->create();
    $this->actingAs($nonAdmin)
        ->get(route('admin.properties.logo', $property))
        ->assertNotFound();

    expect(app(RemovePropertyLogo::class)($admin, $property))->toBeTrue();
    $this->actingAs($admin)
        ->get(route('admin.properties.logo', $property))
        ->assertNotFound();
});

test('photos enforce limit, reorder, delete, and scope media route by property', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();
    $otherProperty = Property::factory()->create();

    app(UploadPropertyPhotos::class)($admin, $property, [
        UploadedFile::fake()->image('one.jpg', 200, 200),
        UploadedFile::fake()->image('two.png', 200, 200),
    ]);

    $photos = $property->getMedia(Property::PHOTOS);
    expect($photos)->toHaveCount(2);

    app(ReorderPropertyPhotos::class)($admin, $property, [$photos[1]->id, $photos[0]->id]);
    expect($property->refresh()->getMedia(Property::PHOTOS)->pluck('id')->all())
        ->toBe([$photos[1]->id, $photos[0]->id]);

    // Serving a photo checks property ownership.
    $this->actingAs($admin)
        ->get(route('admin.properties.photos.show', ['property' => $property->code, 'media' => $photos[0]->id]))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('admin.properties.photos.show', ['property' => $otherProperty->code, 'media' => $photos[0]->id]))
        ->assertNotFound();

    // Foreign delete refused.
    expect(fn () => app(RemovePropertyPhoto::class)($admin, $otherProperty, $photos[0]->id))
        ->toThrow(ActionRefused::class);

    app(RemovePropertyPhoto::class)($admin, $property, $photos[0]->id);
    expect($property->refresh()->getMedia(Property::PHOTOS))->toHaveCount(1);

    // Exceeding 20 photo limit refuses without storing any from the batch.
    $batch = [];
    for ($i = 0; $i < Property::PHOTO_LIMIT; $i++) {
        $batch[] = UploadedFile::fake()->image("extra-{$i}.jpg", 50, 50);
    }

    expect(fn () => app(UploadPropertyPhotos::class)($admin, $property, $batch))
        ->toThrow(ActionRefused::class);
    expect($property->refresh()->getMedia(Property::PHOTOS))->toHaveCount(1);
});
