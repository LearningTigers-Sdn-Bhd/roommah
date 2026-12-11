<?php

declare(strict_types=1);

use App\Enums\Platform\AmenityType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Platform\Activity;
use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Models\User;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

test('the seeder loads the list and a second run changes nothing, keeping admin edits', function () {
    $this->seed(AmenitySeeder::class);

    $count = Amenity::query()->count();
    $categoryCount = AmenityCategory::query()->count();
    $sample = Amenity::query()->where('name', '24-hour front desk')->sole();
    $sample->load('category');
    $sample->update(['active' => false, 'position' => 9999]);
    $sample->category->update(['name' => 'Renamed by admin']);

    $this->seed(AmenitySeeder::class);

    expect($count)->toBe(398)
        ->and($categoryCount)->toBe(18)
        ->and(Amenity::query()->count())->toBe($count)
        ->and(AmenityCategory::query()->count())->toBe($categoryCount)
        ->and($sample->refresh()->active)->toBeFalse()
        ->and($sample->position)->toBe(9999)
        ->and($sample->category->name)->toBe('Renamed by admin');
});

test('the database enforces the amenity type check and unique names per type', function () {
    $propertyCategory = AmenityCategory::factory()->create(['name' => 'General']);
    Amenity::factory()->inCategory($propertyCategory)->create(['name' => 'Pool']);

    checkAmenityFails('amenities', [
        'name' => 'POOL',
        'type' => AmenityType::Property->value,
        'amenity_category_id' => $propertyCategory->id,
        'position' => 1,
    ]);

    // Another type may reuse the name.
    $room = Amenity::factory()->room()->create(['name' => 'Pool']);
    expect($room->type)->toBe(AmenityType::Room);

    checkAmenityFails('amenity_categories', ['type' => 'suite', 'name' => 'Bad', 'position' => 1]);

    $category = AmenityCategory::factory()->create(['name' => 'Food']);
    checkAmenityFails('amenity_categories', ['type' => $category->type->value, 'name' => 'FOOD', 'position' => 1]);

    checkAmenityFails('amenities', [
        'name' => 'Bad category type',
        'type' => AmenityType::Room->value,
        'amenity_category_id' => $propertyCategory->id,
        'position' => 1,
    ]);

    checkAmenityFails('amenities', [
        'name' => ' Unknown type ',
        'type' => 'suite',
        'amenity_category_id' => $propertyCategory->id,
        'position' => 1,
    ]);
});

test('a room type turns room amenities on and off, refusing a property amenity and an archived type', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $balcony = Amenity::factory()->room()->create(['name' => 'Balcony']);
    $pool = Amenity::factory()->create(['name' => 'Pool']);
    $url = route('rooms.room-types.amenities.update', ['property' => $property->code, 'roomType' => $roomType->id]);

    $this->actingAs($owner)->put($url, ['amenity_id' => $balcony->id, 'active' => true])
        ->assertSessionHasNoErrors();

    expect($roomType->refresh()->amenities()->pluck('amenities.id')->all())->toBe([$balcony->id])
        ->and(Activity::query()->where('event', 'room_type.amenities_changed')->sole()->property_id)->toBe($property->id);

    $this->actingAs($owner)->put($url, ['amenity_id' => $balcony->id, 'active' => true]);
    expect(Activity::query()->where('event', 'room_type.amenities_changed')->count())->toBe(1);

    $this->actingAs($owner)->put($url, ['amenity_id' => $pool->id, 'active' => true])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($owner)->put($url, ['amenity_id' => 999999, 'active' => true])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($owner)->put($url, ['amenity_id' => $balcony->id, 'active' => false]);
    expect($roomType->refresh()->amenities()->count())->toBe(0);

    $archived = RoomType::factory()->for($property)->archived()->create();
    $this->actingAs($owner)
        ->put(route('rooms.room-types.amenities.update', ['property' => $property->code, 'roomType' => $archived->id]), [
            'amenity_id' => $balcony->id,
            'active' => true,
        ])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
});

test('a retired amenity can be turned off but not on', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $sauna = Amenity::factory()->room()->inactive()->create(['name' => 'Sauna']);
    $url = route('rooms.room-types.amenities.update', ['property' => $property->code, 'roomType' => $roomType->id]);

    $this->actingAs($owner)->put($url, ['amenity_id' => $sauna->id, 'active' => true])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($roomType->refresh()->amenities()->count())->toBe(0);

    $roomType->amenities()->attach($sauna->id);

    $this->actingAs($owner)->put($url, ['amenity_id' => $sauna->id, 'active' => false])
        ->assertSessionHasNoErrors();

    expect($roomType->refresh()->amenities()->count())->toBe(0);
});

test('the property turns property amenities on and off with settings.manage, refusing a room amenity', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $pool = Amenity::factory()->create(['name' => 'Pool']);
    $balcony = Amenity::factory()->room()->create(['name' => 'Balcony']);
    $url = route('property.settings.amenities.update', ['property' => $property->code]);

    $this->actingAs($owner)->get(route('property.settings.amenities.index', ['property' => $property->code]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('property/settings/amenities'));

    $this->actingAs($owner)->put($url, ['amenity_id' => $pool->id, 'active' => true])
        ->assertSessionHasNoErrors();

    expect($property->refresh()->amenities()->pluck('amenities.id')->all())->toBe([$pool->id]);

    $this->actingAs($owner)->put($url, ['amenity_id' => $pool->id, 'active' => true]);
    expect(Activity::query()->where('event', 'property.amenities_changed')->count())->toBe(1);

    $this->actingAs($owner)->put($url, ['amenity_id' => $balcony->id, 'active' => true])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $viewer = amenityViewer($property);
    $this->actingAs($viewer)->get(route('property.settings.amenities.index', ['property' => $property->code]))
        ->assertForbidden();
});

test('a list sent where an amenity id belongs is a field error', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();

    $this->actingAs($owner)
        ->putJson(route('rooms.room-types.amenities.update', ['property' => $property->code, 'roomType' => $roomType->id]), [
            'amenity_id' => [1, 2],
            'active' => true,
        ])
        ->assertJsonValidationErrors('amenity_id');
});

test('the room type page lists active room amenities and the ticked retired ones', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $balcony = Amenity::factory()->room()->create(['name' => 'Balcony']);
    $retired = Amenity::factory()->room()->inactive()->create(['name' => 'Sauna']);
    Amenity::factory()->room()->inactive()->create(['name' => 'Bowling']);
    Amenity::factory()->create(['name' => 'Pool']);
    $roomType->amenities()->attach($retired->id);

    $this->actingAs($owner)
        ->get(route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $roomType->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('amenities.amenities', 2)
            ->where('amenities.amenities.0.name', 'Balcony')
            ->where('amenities.amenities.1.name', 'Sauna')
            ->where('amenities.selected_ids', [$retired->id]));

    expect($balcony->id)->toBeInt();
});

test('amenity routes keep the property and need rooms.manage to change', function () {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $roomType = RoomType::factory()->for($property)->create();
    $viewer = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $theirRoomType = RoomType::factory()->for($other)->create();
    $balcony = Amenity::factory()->room()->create();

    $this->actingAs($viewer)
        ->put(route('rooms.room-types.amenities.update', ['property' => $property->code, 'roomType' => $roomType->id]), [
            'amenity_id' => $balcony->id,
            'active' => true,
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->get(route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => 'abc']))
        ->assertNotFound();
    $this->actingAs($viewer)
        ->get(route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $theirRoomType->id]))
        ->assertNotFound();

    expect($roomType->refresh()->amenities()->count())->toBe(0);
});

test('the database restrains an amenity still in use and cascades the pivots', function () {
    $property = PropertyTestHelper::createProperty();
    $roomType = RoomType::factory()->for($property)->create();
    $freshProperty = Property::factory()->create();
    $roomAmenity = Amenity::factory()->room()->create();
    $propertyAmenity = Amenity::factory()->create();

    $roomType->amenities()->attach($roomAmenity->id);
    $freshProperty->amenities()->attach($propertyAmenity->id);

    expect(fn () => DB::transaction(fn () => Amenity::query()->whereKey($roomAmenity->id)->delete()))
        ->toThrow(QueryException::class);

    $roomType->delete();
    $freshProperty->delete();

    expect(DB::table('room_type_amenities')->count())->toBe(0)
        ->and(DB::table('property_amenities')->count())->toBe(0);
});

function checkAmenityFails(string $table, array $row): void
{
    expect(fn () => DB::transaction(fn () => DB::table($table)->insert([...$row, 'created_at' => now(), 'updated_at' => now()])))
        ->toThrow(QueryException::class);
}

function amenityViewer(Property $property): User
{
    $role = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'Amenity viewer',
        'guard_name' => 'web',
    ]);
    $role->permissions()->attach(
        Permission::query()->where('name', PermissionEnum::RoomsView->value)->sole()->id,
    );

    return PropertyTestHelper::addStaff($property, $role);
}

test('every amenity type a form offers is accepted by the database check', function () {
    foreach (AmenityType::cases() as $type) {
        $category = AmenityCategory::factory()->create(['type' => $type, 'name' => 'Type '.$type->value]);
        $amenity = Amenity::factory()->inCategory($category)->create(['name' => 'Item '.$type->value]);

        expect($amenity->refresh()->type)->toBe($type);
    }
});

test('the property amenities list query count does not grow with the number of amenities', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $url = route('property.settings.amenities.index', ['property' => $property->code]);

    Amenity::factory()->count(2)->create();

    // Warm the permission and feature caches so both requests start alike.
    $this->actingAs($owner)->get($url)->assertOk();

    DB::enableQueryLog();

    DB::flushQueryLog();
    $this->actingAs($owner)->get($url)->assertOk();
    $twoRows = count(DB::getQueryLog());

    Amenity::factory()->count(18)->create();

    DB::flushQueryLog();
    $this->actingAs($owner)->get($url)->assertOk();
    $twentyRows = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($twentyRows)->toBe($twoRows);
});

test('the database seeder loads the shared amenity list', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Amenity::query()->count())->toBe(398)
        ->and(AmenityCategory::query()->count())->toBe(18);
});
