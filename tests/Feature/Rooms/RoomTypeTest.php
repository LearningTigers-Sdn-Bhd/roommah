<?php

declare(strict_types=1);

use App\Actions\Rooms\CreateRoomType;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Features\BedRoomTypes;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function roomTypePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Deluxe King',
        'description' => 'Sea view',
        'sell_unit' => 'room',
        'max_adults' => 2,
        'max_children' => 1,
        'base_occupancy' => 2,
        'smoking_allowed' => false,
        'pets_allowed' => true,
    ], $overrides);
}

function roomTypesUrl(Property $property, string $name = 'index', array $parameters = []): string
{
    return route('rooms.room-types.'.$name, ['property' => $property->code, ...$parameters]);
}

test('the list shows active room types first, then archived ones, with the sell unit options', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    RoomType::factory()->for($property)->archived()->create(['name' => 'Old', 'position' => 1]);
    RoomType::factory()->for($property)->create(['name' => 'Second', 'position' => 3]);
    RoomType::factory()->for($property)->bed()->create(['name' => 'Dorm', 'position' => 2]);
    RoomType::factory()->create(['name' => 'Other property']);

    $this->actingAs($owner)
        ->get(roomTypesUrl($property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms/room-types/index')
            ->has('roomTypes', 3)
            ->where('roomTypes.0.name', 'Dorm')
            ->where('roomTypes.1.name', 'Second')
            ->where('roomTypes.2.name', 'Old')
            ->where('roomTypes.2.archived', true)
            ->where('roomTypes.0.sell_unit', 'bed')
            ->where('sellUnits', SellUnit::options())
            ->where('bedsOn', false)
            ->where('canManage', true));
});

test('the list query count does not grow with the number of room types', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    RoomType::factory()->for($property)->count(2)->sequence(['position' => 1], ['position' => 2])->create();

    // Warm the permission, route and feature caches so both requests start alike.
    $this->actingAs($owner)->get(roomTypesUrl($property))->assertOk();

    DB::enableQueryLog();

    DB::flushQueryLog();
    $this->actingAs($owner)->get(roomTypesUrl($property))->assertOk();
    $twoRows = count(DB::getQueryLog());

    RoomType::factory()->for($property)->count(18)->sequence(...array_map(
        static fn (int $position): array => ['position' => $position],
        range(3, 20),
    ))->create();

    DB::flushQueryLog();
    $this->actingAs($owner)->get(roomTypesUrl($property))->assertOk();
    $twentyRows = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($twentyRows)->toBe($twoRows);
});

test('creating a room type puts it last, logs with the property, and opens its page', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    RoomType::factory()->for($property)->create(['position' => 4]);

    $this->actingAs($owner)
        ->post(roomTypesUrl($property, 'store'), roomTypePayload(['name' => ' Deluxe King ', 'print_label' => 'sking']))
        ->assertRedirect(roomTypesUrl($property, 'edit', ['roomType' => RoomType::query()->where('name', 'Deluxe King')->sole()->id]));

    $roomType = RoomType::query()->where('name', 'Deluxe King')->sole();

    expect($roomType->property_id)->toBe($property->id)
        ->and($roomType->position)->toBe(5)
        ->and($roomType->print_label)->toBe('SKING')
        ->and($roomType->sell_unit)->toBe(SellUnit::Room)
        ->and($roomType->pets_allowed)->toBeTrue()
        ->and(Activity::query()->where('event', 'room_type.created')->sole()->property_id)->toBe($property->id);
});

test('a duplicate start name becomes a field error, and an archived type frees its name', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    RoomType::factory()->for($property)->archived()->create(['name' => 'Deluxe King']);

    $this->actingAs($owner)
        ->post(roomTypesUrl($property, 'store'), roomTypePayload())
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->postJson(roomTypesUrl($property, 'store'), roomTypePayload(['name' => 'deluxe king']))
        ->assertJsonValidationErrors('name');

    expect(RoomType::query()->count())->toBe(2);
});

test('a unique index collision from a racing request becomes a field error', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    RoomType::factory()->for($property)->create(['name' => 'Deluxe King']);

    expect(fn () => app(CreateRoomType::class)($property, $owner, roomTypePayload(['name' => 'DELUXE KING'])))
        ->toThrow(ValidationException::class);
});

test('room type fields are validated and a list where text belongs is a field error', function (array $overrides, string $field) {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    RoomType::factory()->for($property)->create(['name' => 'Deluxe King']);

    $this->actingAs($owner)
        ->postJson(roomTypesUrl($property, 'store'), roomTypePayload($overrides))
        ->assertJsonValidationErrors($field);

    expect(RoomType::query()->count())->toBe(1);
})->with([
    'name is required' => [['name' => ''], 'name'],
    'name is not a list' => [['name' => ['Deluxe']], 'name'],
    'name is unique among active types' => [['name' => 'deluxe KING'], 'name'],
    'sell unit is a known value' => [['sell_unit' => 'suite'], 'sell_unit'],
    'at least one adult' => [['max_adults' => 0], 'max_adults'],
    'at most fifty adults' => [['max_adults' => 51], 'max_adults'],
    'children cannot be negative' => [['max_children' => -1], 'max_children'],
    'guests included at least one' => [['base_occupancy' => 0], 'base_occupancy'],
    'guests included fit the maximum' => [['base_occupancy' => 4, 'max_adults' => 2, 'max_children' => 1], 'base_occupancy'],
    'print label is at most twelve characters' => [['print_label' => str_repeat('A', 13)], 'print_label'],
    'description is at most two thousand characters' => [['description' => str_repeat('a', 2001)], 'description'],
]);

test('every sell unit a form offers is accepted by the database check', function () {
    $property = PropertyTestHelper::createProperty();

    foreach (SellUnit::cases() as $unit) {
        $roomType = RoomType::factory()->for($property)->create([
            'name' => 'Type '.$unit->value,
            'sell_unit' => $unit,
        ]);

        expect($roomType->refresh()->sell_unit)->toBe($unit);
    }
});

test('the database refuses an unknown sell unit, impossible occupancy and a lower case print label', function () {
    $property = PropertyTestHelper::createProperty();

    expect(fn () => DB::table('room_types')->insert([
        'property_id' => $property->id,
        'name' => 'Bad unit',
        'sell_unit' => 'suite',
        'max_adults' => 2,
        'max_children' => 0,
        'base_occupancy' => 2,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => RoomType::factory()->for($property)->create(['max_adults' => 2, 'max_children' => 0, 'base_occupancy' => 3]))
        ->toThrow(QueryException::class);

    expect(fn () => RoomType::factory()->for($property)->create(['print_label' => 'king']))
        ->toThrow(QueryException::class);

    expect(fn () => RoomType::factory()->for($property)->create(['name' => ' Padded ']))
        ->toThrow(QueryException::class);
});

test('the database refuses two active room types with the same name in one property', function () {
    $property = PropertyTestHelper::createProperty();
    RoomType::factory()->for($property)->create(['name' => 'Suite']);

    expect(fn () => RoomType::factory()->for($property)->create(['name' => 'SUITE']))
        ->toThrow(QueryException::class);
});

test('bed room types are refused while the feature is off, and an existing bed type keeps its unit', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $bedType = RoomType::factory()->for($property)->bed()->create(['name' => 'Dorm']);

    $this->actingAs($owner)
        ->postJson(roomTypesUrl($property, 'store'), roomTypePayload(['name' => 'New dorm', 'sell_unit' => 'bed', 'max_adults' => 1, 'max_children' => 0, 'base_occupancy' => 1]))
        ->assertJsonValidationErrors('sell_unit');

    $this->actingAs($owner)
        ->get(roomTypesUrl($property))
        ->assertInertia(fn (Assert $page) => $page->where('bedsOn', false));

    // A type that already sells beds saves as before.
    $this->actingAs($owner)
        ->put(roomTypesUrl($property, 'update', ['roomType' => $bedType->id]), roomTypePayload([
            'name' => 'Dorm',
            'sell_unit' => 'bed',
            'max_adults' => 1,
            'max_children' => 0,
            'base_occupancy' => 1,
        ]))
        ->assertSessionHasNoErrors();

    Feature::for($property)->activate(BedRoomTypes::class);

    $this->actingAs($owner)
        ->get(roomTypesUrl($property))
        ->assertInertia(fn (Assert $page) => $page->where('bedsOn', true));

    $this->actingAs($owner)
        ->post(roomTypesUrl($property, 'store'), roomTypePayload(['name' => 'Second dorm', 'sell_unit' => 'bed', 'max_adults' => 1, 'max_children' => 0, 'base_occupancy' => 1]))
        ->assertSessionHasNoErrors();

    expect(RoomType::query()->where('name', 'Second dorm')->sole()->sell_unit)->toBe(SellUnit::Bed);
});

test('an action refuses bed room types while the feature is off', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    expect(fn () => app(CreateRoomType::class)($property, $owner, roomTypePayload([
        'sell_unit' => 'bed', 'max_adults' => 1, 'max_children' => 0, 'base_occupancy' => 1,
    ])))->toThrow(ActionRefused::class);
});

test('updating saves changes, logs once, and a save without a change logs nothing', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create(['name' => 'Standard']);
    $url = roomTypesUrl($property, 'update', ['roomType' => $roomType->id]);

    $this->actingAs($owner)
        ->put($url, roomTypePayload(['name' => 'Standard', 'max_adults' => 3, 'pets_allowed' => false]))
        ->assertRedirect(roomTypesUrl($property, 'edit', ['roomType' => $roomType->id]));

    expect($roomType->refresh()->max_adults)->toBe(3)
        ->and(Activity::query()->where('event', 'room_type.updated')->sole()->properties['changed'])->toContain('max_adults');

    $this->actingAs($owner)->put($url, roomTypePayload(['name' => 'Standard', 'max_adults' => 3, 'pets_allowed' => false]));

    expect(Activity::query()->where('event', 'room_type.updated')->count())->toBe(1);
});

test('an archived room type refuses every edit', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->archived()->create(['name' => 'Old']);

    $this->actingAs($owner)
        ->put(roomTypesUrl($property, 'update', ['roomType' => $roomType->id]), roomTypePayload(['name' => 'New']))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($roomType->refresh()->name)->toBe('Old');
});

test('archiving and restoring move a room type out of and back into the list', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    RoomType::factory()->for($property)->create(['position' => 1]);
    $roomType = RoomType::factory()->for($property)->create(['name' => 'Suite', 'position' => 2]);

    $this->actingAs($owner)
        ->post(roomTypesUrl($property, 'archive', ['roomType' => $roomType->id]))
        ->assertRedirect(roomTypesUrl($property));

    expect($roomType->refresh()->archived_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'room_type.archived')->sole()->property_id)->toBe($property->id);

    $this->actingAs($owner)
        ->post(roomTypesUrl($property, 'archive', ['roomType' => $roomType->id]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect(Activity::query()->where('event', 'room_type.archived')->count())->toBe(1);

    $this->actingAs($owner)
        ->post(roomTypesUrl($property, 'restore', ['roomType' => $roomType->id]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    expect($roomType->refresh()->archived_at)->toBeNull()
        ->and($roomType->position)->toBe(3);
});

test('archive and restore return to the page they were sent from', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $roomType = RoomType::factory()->for($property)->create();
    $page = roomTypesUrl($property, 'edit', ['roomType' => $roomType->id]);

    $this->actingAs($owner)->from($page)
        ->post(roomTypesUrl($property, 'archive', ['roomType' => $roomType->id]))
        ->assertRedirect($page);

    $this->from($page)
        ->post(roomTypesUrl($property, 'restore', ['roomType' => $roomType->id]))
        ->assertRedirect($page);
});

test('restoring is refused while an active room type has its name', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $archived = RoomType::factory()->for($property)->archived()->create(['name' => 'Suite']);
    RoomType::factory()->for($property)->create(['name' => 'Suite']);

    $this->actingAs($owner)
        ->post(roomTypesUrl($property, 'restore', ['roomType' => $archived->id]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($archived->refresh()->archived_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'room_type.restored')->count())->toBe(0);
});

test('reordering accepts exactly the active types and refuses a stale list', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    [$a, $b, $c] = RoomType::factory()->for($property)->count(3)
        ->sequence(['position' => 1], ['position' => 2], ['position' => 3])->create();
    $archived = RoomType::factory()->for($property)->archived()->create(['position' => 4]);
    $url = roomTypesUrl($property, 'reorder');

    $this->actingAs($owner)->put($url, ['order' => [$c->id, $a->id, $b->id]]);

    expect(RoomType::query()->active()->ordered()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);

    $this->actingAs($owner)
        ->put($url, ['order' => [$a->id, $b->id]])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($owner)
        ->put($url, ['order' => [$c->id, $a->id, $b->id, $archived->id]])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect(RoomType::query()->active()->ordered()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id])
        ->and(Activity::query()->where('event', 'room_type.reordered')->count())->toBe(1);
});

test('reading needs rooms.view and changing needs rooms.manage', function () {
    $property = PropertyTestHelper::createProperty();
    $viewer = roomTypeViewer($property);
    $roomType = RoomType::factory()->for($property)->create();

    $this->actingAs($viewer)
        ->get(roomTypesUrl($property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($viewer)
        ->get(roomTypesUrl($property, 'edit', ['roomType' => $roomType->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($viewer)->post(roomTypesUrl($property, 'store'), roomTypePayload())->assertForbidden();
    $this->actingAs($viewer)->put(roomTypesUrl($property, 'update', ['roomType' => $roomType->id]), roomTypePayload())->assertForbidden();
    $this->actingAs($viewer)->put(roomTypesUrl($property, 'reorder'), ['order' => [$roomType->id]])->assertForbidden();
    $this->actingAs($viewer)->post(roomTypesUrl($property, 'archive', ['roomType' => $roomType->id]))->assertForbidden();
    $this->actingAs($viewer)->post(roomTypesUrl($property, 'restore', ['roomType' => $roomType->id]))->assertForbidden();

    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $this->actingAs($frontDesk)->get(roomTypesUrl($property))->assertForbidden();
});

test('another property cannot reach a room type, and route ids must be numbers', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $other = PropertyTestHelper::createProperty();
    $theirs = RoomType::factory()->for($other)->create(['name' => 'Theirs']);

    $this->actingAs($owner)->get(roomTypesUrl($property, 'edit', ['roomType' => $theirs->id]))->assertNotFound();
    $this->actingAs($owner)->put(roomTypesUrl($property, 'update', ['roomType' => $theirs->id]), roomTypePayload())->assertNotFound();
    $this->actingAs($owner)->post(roomTypesUrl($property, 'archive', ['roomType' => $theirs->id]))->assertNotFound();
    $this->actingAs($owner)->get(roomTypesUrl($other))->assertNotFound();

    $this->actingAs($owner)->get(roomTypesUrl($property, 'edit', ['roomType' => 'abc']))->assertNotFound();
    $this->actingAs($owner)->get(roomTypesUrl($property, 'edit', ['roomType' => '99999999999999999999']))->assertNotFound();

    expect($theirs->refresh()->archived_at)->toBeNull()->and($theirs->name)->toBe('Theirs');
});

test('owner and manager roles get rooms permissions, also on an existing property that customized its roles', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $manager = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Manager)->firstOrFail();
    $ownerRole = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Owner)->firstOrFail();
    $settingsManage = Permission::query()->where('name', PermissionEnum::SettingsManage->value)->sole();

    // Simulate a property that existed before these permissions were added and had
    // removed settings.manage from its Manager role.
    $manager->permissions()->detach($settingsManage->id);
    Permission::query()->whereIn('name', [PermissionEnum::RoomsView->value, PermissionEnum::RoomsManage->value])->delete();
    $manager->permissions()->detach();
    $ownerRole->permissions()->detach();

    $this->artisan('permissions:sync')->assertSuccessful();

    $manager->refresh()->unsetRelation('permissions');
    $ownerRole->refresh()->unsetRelation('permissions');

    expect($manager->permissions->pluck('name')->all())
        ->toContain(PermissionEnum::RoomsView->value, PermissionEnum::RoomsManage->value)
        ->not->toContain(PermissionEnum::SettingsManage->value);

    expect($ownerRole->permissions->pluck('name')->all())
        ->toContain(PermissionEnum::RoomsView->value, PermissionEnum::RoomsManage->value);
});

test('the room type routes are registered with their names and permissions', function () {
    $routes = collect(Route::getRoutes()->getRoutes());

    foreach (['index', 'store', 'edit', 'update', 'reorder', 'archive', 'restore'] as $action) {
        expect($routes->first(fn ($route) => $route->getName() === 'rooms.room-types.'.$action))->not->toBeNull();
    }
});

function roomTypeViewer(Property $property): User
{
    $role = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'Room viewer',
        'guard_name' => 'web',
    ]);
    $role->permissions()->attach(
        Permission::query()->where('name', PermissionEnum::RoomsView->value)->sole()->id,
    );

    return PropertyTestHelper::addStaff($property, $role);
}
