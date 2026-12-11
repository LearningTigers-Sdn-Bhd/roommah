<?php

declare(strict_types=1);

use App\Models\Rooms\RoomType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PropertyTestHelper;

test('a list or null where room type text belongs is a field error', function (string $field, mixed $value) {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create(['description' => 'Keep me', 'print_label' => 'KEEP']);

    $this->actingAs($owner)
        ->putJson(route('rooms.room-types.update', ['property' => $property->code, 'roomType' => $roomType->id]), [
            'name' => 'Deluxe', 'sell_unit' => 'room', 'max_adults' => 2, 'max_children' => 0, 'base_occupancy' => 2,
            $field => $value,
        ])
        ->assertJsonValidationErrors($field);

    expect($roomType->refresh()->description)->toBe('Keep me')->and($roomType->print_label)->toBe('KEEP');
})->with([
    'sell unit list' => ['sell_unit', ['bed']],
    'description list' => ['description', ['x']],
    'print label list' => ['print_label', ['x']],
    'name list' => ['name', ['x']],
    'adults list' => ['max_adults', ['x']],
    'adults exponent' => ['max_adults', '1e99999999'],
    'guests huge' => ['base_occupancy', '99999999999999999999'],
    'children list' => ['max_children', ['x']],
    'smoking list' => ['smoking_allowed', ['x']],
    'smoking null' => ['smoking_allowed', null],
]);

test('an order with text keys is a field error', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $one = RoomType::factory()->for($property)->create();
    $two = RoomType::factory()->for($property)->create();

    $this->actingAs($owner)
        ->putJson(route('rooms.room-types.reorder', ['property' => $property->code]), ['order' => ['x' => $two->id, 'y' => $one->id]])
        ->assertJsonValidationErrors('order');
});

test('renaming a room type confirms the new name', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create(['name' => 'Old']);

    $this->actingAs($owner)
        ->put(route('rooms.room-types.update', ['property' => $property->code, 'roomType' => $roomType->id]), [
            'name' => 'New', 'sell_unit' => 'room', 'max_adults' => 2, 'max_children' => 0, 'base_occupancy' => 2,
        ])
        ->assertSessionHas('inertia.flash_data.toast.message', 'New saved.');
});

test('a damaged photo is refused with a reason', function (string $name, string $contents) {
    Storage::fake('local');
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $file = UploadedFile::fake()->createWithContent($name, $contents);

    $this->actingAs($owner)
        ->post(route('rooms.room-types.photos.store', ['property' => $property->code, 'roomType' => $roomType->id]), ['photos' => [$file]])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($roomType->refresh()->getMedia(RoomType::PHOTOS))->toHaveCount(0);
})->with([
    'jpeg header only' => ['a.jpg', fn () => "\xFF\xD8\xFF\xC0".pack('n', 17)."\x08".pack('n', 40).pack('n', 60)."\x03\x01\x11\x00\x02\x11\x01\x03\x11\x01\xFF\xD9"],
    'png cut short' => ['a.png', function (): string {
        ob_start();
        imagepng(imagecreatetruecolor(200, 200));

        return substr((string) ob_get_clean(), 0, 60);
    }],
]);

test('a see-through PNG stays see-through', function () {
    Storage::fake('local');
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $image = imagecreatetruecolor(10, 10);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    ob_start();
    imagepng($image);
    $file = UploadedFile::fake()->createWithContent('a.png', (string) ob_get_clean());

    $this->actingAs($owner)
        ->post(route('rooms.room-types.photos.store', ['property' => $property->code, 'roomType' => $roomType->id]), ['photos' => [$file]])
        ->assertSessionHasNoErrors();

    $media = $roomType->refresh()->getMedia(RoomType::PHOTOS)->sole();
    $stored = imagecreatefrompng($media->getPath());
    expect((imagecolorat($stored, 5, 5) >> 24) & 0x7F)->toBe(127);
});

test('bad amenity ids and switches are field errors or refusals', function (mixed $id, mixed $active) {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    $response = $this->actingAs($owner)->putJson(route('property.settings.amenities.update', ['property' => $property->code]), ['amenity_id' => $id, 'active' => $active]);

    expect($response->getStatusCode())->toBeLessThan(500);
})->with([
    [['x'], true], ['abc', true], ['99999999999999999999', true], [9223372036854775807, true], [1, ['x']],
]);
