<?php

declare(strict_types=1);

use App\Actions\Property\UploadPropertyPhotos;
use App\Actions\Rooms\RemoveRoomTypePhoto;
use App\Actions\Rooms\ReorderRoomTypePhotos;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Models\User;
use App\Support\PhotoSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\GpsJpeg;
use Tests\Support\PropertyTestHelper;

beforeEach(function () {
    Storage::fake('local');
    config()->set('media-library.disk_name', 'local');
});

function roomTypePhotoUrl(Property $property, RoomType $roomType, string $name = 'photos.store', array $parameters = []): string
{
    return route('rooms.room-types.'.$name, [
        'property' => $property->code,
        'roomType' => $roomType->id,
        ...$parameters,
    ]);
}

function roomTypePhotoStoredPath(RoomType $roomType, int $id): string
{
    $media = $roomType->getMedia(RoomType::PHOTOS)->firstWhere('id', $id);

    return Storage::disk($media->disk)->path($media->getPathRelativeToRoot());
}

/**
 * A JPEG header that reports 6000x4001 pixels (24 megapixels and a bit) without
 * holding any pixel data, so the test never allocates the memory the guard prevents.
 */
function hugeJpegContents(): string
{
    $frame = "\xFF\xC0".pack('n', 17)."\x08".pack('n', 4001).pack('n', 6000)."\x03"
        ."\x01\x11\x00\x02\x11\x01\x03\x11\x01";

    return "\xFF\xD8".$frame."\xFF\xD9";
}

test('an uploaded JPEG is cleaned: no location data and the EXIF rotation is applied', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $path = tempnam(sys_get_temp_dir(), 'gps').'.jpg';
    GpsJpeg::write($path);

    $file = UploadedFile::fake()->createWithContent('phone.jpg', (string) file_get_contents($path));
    @unlink($path);

    $this->actingAs($owner)
        ->post(roomTypePhotoUrl($property, $roomType), ['photos' => [$file]])
        ->assertSessionHasNoErrors();

    $media = $roomType->refresh()->getMedia(RoomType::PHOTOS)->sole();
    $stored = roomTypePhotoStoredPath($roomType, $media->id);

    expect($media->disk)->toBe('local')
        ->and($media->file_name)->toMatch('/^[0-9a-f-]{36}\.jpg$/')
        ->and(file_exists($stored))->toBeTrue()
        ->and(Activity::query()->where('event', 'room_type.updated')->sole()->property_id)->toBe($property->id);

    $exif = @exif_read_data($stored);
    $size = getimagesize($stored);

    expect($exif['GPSLatitude'] ?? null)->toBeNull()
        ->and($size[0])->toBe(20)
        ->and($size[1])->toBe(40)
        ->and($size['mime'])->toBe('image/jpeg')
        ->and(str_contains((string) file_get_contents($stored), 'Exif'))->toBeFalse();
});

test('the edit page lists the photos with private urls and the upload rules', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();

    $this->actingAs($owner)
        ->post(roomTypePhotoUrl($property, $roomType), ['photos' => [UploadedFile::fake()->image('a.jpg')]]);

    $media = $roomType->refresh()->getMedia(RoomType::PHOTOS)->sole();

    $this->actingAs($owner)
        ->get(route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $roomType->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms/room-types/edit')
            ->has('photos', 1)
            ->where('photos.0.id', $media->id)
            ->where('photos.0.url', roomTypePhotoUrl($property, $roomType, 'photos.show', ['photo' => $media->id]))
            ->where('photoLimit', RoomType::PHOTO_LIMIT)
            ->where('photoMaxKb', RoomType::PHOTO_MAX_KB));

    $this->actingAs($owner)
        ->get(roomTypePhotoUrl($property, $roomType, 'photos.show', ['photo' => $media->id]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('photos refuse non-images, big files, too many megapixels, too many photos and archived types', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();

    $this->actingAs($owner)
        ->postJson(roomTypePhotoUrl($property, $roomType), ['photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])
        ->assertJsonValidationErrors('photos.0');

    $this->actingAs($owner)
        ->postJson(roomTypePhotoUrl($property, $roomType), ['photos' => [UploadedFile::fake()->image('big.jpg')->size(RoomType::PHOTO_MAX_KB + 1)]])
        ->assertJsonValidationErrors('photos.0');

    $this->actingAs($owner)
        ->post(roomTypePhotoUrl($property, $roomType), ['photos' => [UploadedFile::fake()->createWithContent('huge.jpg', hugeJpegContents())]])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($roomType->refresh()->getMedia(RoomType::PHOTOS))->toHaveCount(0);

    $files = static fn (int $count): array => array_map(
        static fn (int $index): UploadedFile => UploadedFile::fake()->image("p{$index}.jpg"),
        range(1, $count),
    );

    $this->actingAs($owner)
        ->post(roomTypePhotoUrl($property, $roomType), ['photos' => $files(RoomType::PHOTO_LIMIT)])
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->post(roomTypePhotoUrl($property, $roomType), ['photos' => $files(1)])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $archived = RoomType::factory()->for($property)->archived()->create();
    $this->actingAs($owner)
        ->post(roomTypePhotoUrl($property, $archived), ['photos' => $files(1)])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($roomType->refresh()->getMedia(RoomType::PHOTOS))->toHaveCount(RoomType::PHOTO_LIMIT)
        ->and($archived->refresh()->getMedia(RoomType::PHOTOS))->toHaveCount(0);
});

test('photos reorder and remove, and refuse another room type, an archived type and a stale order', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $other = RoomType::factory()->for($property)->create();
    $archived = RoomType::factory()->for($property)->archived()->create();

    $this->actingAs($owner)->post(roomTypePhotoUrl($property, $roomType), [
        'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
    ]);
    $this->actingAs($owner)->post(roomTypePhotoUrl($property, $other), [
        'photos' => [UploadedFile::fake()->image('c.jpg')],
    ]);

    [$first, $second] = $roomType->refresh()->getMedia(RoomType::PHOTOS)->pluck('id')->all();
    $foreign = $other->refresh()->getFirstMedia(RoomType::PHOTOS)->id;

    $this->actingAs($owner)
        ->put(roomTypePhotoUrl($property, $roomType, 'photos.reorder'), ['order' => [$second, $first]])
        ->assertSessionHasNoErrors();

    expect($roomType->refresh()->getMedia(RoomType::PHOTOS)->pluck('id')->all())->toBe([$second, $first]);

    $this->actingAs($owner)
        ->put(roomTypePhotoUrl($property, $roomType, 'photos.reorder'), ['order' => [$first, $foreign]])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($owner)
        ->delete(roomTypePhotoUrl($property, $roomType, 'photos.destroy', ['photo' => $foreign]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($other->refresh()->getMedia(RoomType::PHOTOS))->toHaveCount(1);

    $logCount = Activity::query()->count();
    $this->actingAs($owner)
        ->put(roomTypePhotoUrl($property, $roomType, 'photos.reorder'), ['order' => [$second, $first]]);

    expect(Activity::query()->count())->toBe($logCount);

    $this->actingAs($owner)
        ->delete(roomTypePhotoUrl($property, $roomType, 'photos.destroy', ['photo' => $first]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    expect($roomType->refresh()->getMedia(RoomType::PHOTOS)->pluck('id')->all())->toBe([$second]);

    expect(fn () => app(RemoveRoomTypePhoto::class)($owner, $archived, $second))->toThrow(ActionRefused::class);
    expect(fn () => app(ReorderRoomTypePhotos::class)($owner, $archived, []))->toThrow(ActionRefused::class);
});

test('photo routes need rooms.view to read and rooms.manage to change, and stay in the property', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $viewer = roomTypeViewerForPhotos($property);
    $outsider = PropertyTestHelper::createProperty();

    $this->actingAs($owner)
        ->post(roomTypePhotoUrl($property, $roomType), ['photos' => [UploadedFile::fake()->image('a.jpg')]]);
    $media = $roomType->refresh()->getFirstMedia(RoomType::PHOTOS);

    $this->actingAs($viewer)
        ->get(route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $roomType->id]))
        ->assertOk();

    $this->actingAs($viewer)
        ->get(roomTypePhotoUrl($property, $roomType, 'photos.show', ['photo' => $media->id]))
        ->assertOk();

    $this->actingAs($viewer)
        ->post(roomTypePhotoUrl($property, $roomType), ['photos' => [UploadedFile::fake()->image('b.jpg')]])
        ->assertForbidden();
    $this->actingAs($viewer)
        ->put(roomTypePhotoUrl($property, $roomType, 'photos.reorder'), ['order' => [$media->id]])
        ->assertForbidden();
    $this->actingAs($viewer)
        ->delete(roomTypePhotoUrl($property, $roomType, 'photos.destroy', ['photo' => $media->id]))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get(route('rooms.room-types.edit', ['property' => $outsider->code, 'roomType' => $roomType->id]))
        ->assertNotFound();
    $this->actingAs($owner)
        ->get(roomTypePhotoUrl($property, $roomType, 'photos.show', ['photo' => 'abc']))
        ->assertNotFound();
    $this->actingAs($owner)
        ->get(roomTypePhotoUrl($property, $roomType, 'photos.show', ['photo' => '99999999999999999999']))
        ->assertNotFound();

    expect($roomType->refresh()->getMedia(RoomType::PHOTOS))->toHaveCount(1);
});

test('a property photo is cleaned the same way', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();
    $path = tempnam(sys_get_temp_dir(), 'gps').'.jpg';
    GpsJpeg::write($path);
    $file = UploadedFile::fake()->createWithContent('phone.jpg', (string) file_get_contents($path));
    @unlink($path);

    app(UploadPropertyPhotos::class)($admin, $property, [$file]);

    $media = $property->refresh()->getFirstMedia(Property::PHOTOS);
    $stored = Storage::disk($media->disk)->path($media->getPathRelativeToRoot());
    $size = getimagesize($stored);

    expect(@exif_read_data($stored)['GPSLatitude'] ?? null)->toBeNull()
        ->and($size[0])->toBe(20)
        ->and($size[1])->toBe(40);

    expect(app(PhotoSanitizer::class))->toBeInstanceOf(PhotoSanitizer::class);
});

function roomTypeViewerForPhotos(Property $property): User
{
    $role = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'Photo viewer',
        'guard_name' => 'web',
    ]);
    $role->permissions()->attach(
        Permission::query()->where('name', PermissionEnum::RoomsView->value)->sole()->id,
    );

    return PropertyTestHelper::addStaff($property, $role);
}
