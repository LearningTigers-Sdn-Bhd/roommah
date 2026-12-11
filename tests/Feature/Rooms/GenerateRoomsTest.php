<?php

declare(strict_types=1);

use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomType;
use Tests\Support\RoomTestHelper;

/**
 * @return array<string, mixed>
 */
function generationInput(RoomType $roomType, array $overrides = []): array
{
    return array_merge(['mode' => 'list', 'room_type_id' => $roomType->id], $overrides);
}

function generationUrl(Property $property, string $name = 'generate'): string
{
    return route('rooms.rooms.'.$name, ['property' => $property->code]);
}

function generationIndex(Property $property): string
{
    return route('rooms.rooms.index', ['property' => $property->code]);
}

test('a list creates rooms in the chosen group, keeps zero padding and puts them last', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $group = RoomGroup::factory()->for($property)->create(['name' => 'Wing A']);
    $existing = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'position' => 7]);

    $this->actingAs($owner)
        ->post(generationUrl($property), generationInput($type, [
            'room_group_id' => $group->id,
            'list' => ' 202-204, 01-02, Villa 3 ',
        ]))
        ->assertRedirect(generationIndex($property))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '6 rooms created.']);

    $rooms = Room::query()
        ->where('property_id', $property->id)
        ->whereKeyNot($existing->id)
        ->orderBy('position')
        ->get();

    expect($rooms->pluck('number')->all())->toBe(['202', '203', '204', '01', '02', 'Villa 3'])
        ->and($rooms->pluck('position')->all())->toBe([8, 9, 10, 11, 12, 13])
        ->and($rooms->pluck('room_group_id')->unique()->all())->toBe([$group->id])
        ->and($rooms->pluck('room_type_id')->unique()->all())->toBe([$type->id])
        ->and(Activity::query()->where('event', 'room.generated')->sole()->property_id)->toBe($property->id)
        ->and(Activity::query()->where('event', 'room.generated')->sole()->properties['count'])->toBe(6);
});

test('a floors run reuses existing floor groups and creates the missing ones', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $existing = RoomGroup::factory()->for($property)->create(['name' => 'floor 1', 'position' => 4]);

    $this->actingAs($owner)
        ->post(generationUrl($property), generationInput($type, [
            'mode' => 'floors',
            'floor_from' => 1,
            'floor_to' => 2,
            'room_from' => '01',
            'room_to' => '02',
        ]))
        ->assertSessionHasNoErrors();

    $floorTwo = RoomGroup::query()->where('property_id', $property->id)->where('name', 'Floor 2')->sole();

    expect(RoomGroup::query()->where('property_id', $property->id)->count())->toBe(2)
        ->and($floorTwo->position)->toBe(5)
        ->and(Room::query()->where('property_id', $property->id)->where('number', '101')->sole()->room_group_id)->toBe($existing->id)
        ->and(Room::query()->where('property_id', $property->id)->where('number', '201')->sole()->room_group_id)->toBe($floorTwo->id)
        ->and(Room::query()->where('property_id', $property->id)->pluck('number')->sort()->values()->all())->toBe(['101', '102', '201', '202']);
});

test('a run is all or nothing and names the numbers that are taken', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '102']);

    $this->actingAs($owner)
        ->post(generationUrl($property), generationInput($type, ['list' => '101-103']))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error')
        ->assertSessionHas('inertia.flash_data.toast.message', 'No rooms created. These numbers are already used: 102. Remove them from the list and try again.');

    expect(Room::query()->where('property_id', $property->id)->count())->toBe(1)
        ->and(Activity::query()->where('event', 'room.generated')->count())->toBe(0);
});

test('a number used only by an archived room is free', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id, 'number' => '101']);

    $this->actingAs($owner)
        ->post(generationUrl($property), generationInput($type, ['list' => '101']))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '1 room created.']);
});

test('the room type and group fields refuse bad input as field errors', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $archived = RoomType::factory()->for($property)->archived()->create();
    $theirs = RoomType::factory()->create();
    $theirsGroup = RoomGroup::factory()->create();

    $cases = [
        'mode unknown' => ['mode', 'grid'],
        'mode list' => ['mode', ['list']],
        'mode null' => ['mode', null],
        'mode exponent' => ['mode', '1e99999999'],
        'type archived' => ['room_type_id', $archived->id],
        'type theirs' => ['room_type_id', $theirs->id],
        'type text' => ['room_type_id', 'abc'],
        'type list' => ['room_type_id', [1]],
        'type exponent' => ['room_type_id', '1e99999999'],
        'type huge' => ['room_type_id', '99999999999999999999'],
        'group theirs' => ['room_group_id', $theirsGroup->id],
        'group text' => ['room_group_id', 'abc'],
        'group list' => ['room_group_id', [1]],
    ];

    foreach ($cases as $field => [$key, $value]) {
        $this->actingAs($owner)
            ->postJson(generationUrl($property), generationInput($type, [$key => $value]))
            ->assertJsonValidationErrors($key);
    }

    expect(Room::query()->where('property_id', $property->id)->count())->toBe(0);
});

test('the list field refuses bad input as a field error', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();

    $cases = [
        'required' => '',
        'not text' => ['101'],
        'backwards' => '101-103, 134-102',
        'two prefixes' => 'G1-H4',
        'repeated' => '205, 205',
        'over the limit' => '1-999999',
        'too long' => str_repeat('a', 2001),
    ];

    foreach ($cases as $value) {
        $this->actingAs($owner)
            ->postJson(generationUrl($property), generationInput($type, ['list' => $value]))
            ->assertJsonValidationErrors('list');
    }

    expect(Room::query()->where('property_id', $property->id)->count())->toBe(0);
});

test('the floors fields refuse bad input as a field error', function (array $override, string $field) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();

    $base = ['mode' => 'floors', 'floor_from' => 1, 'floor_to' => 2, 'room_from' => '01', 'room_to' => '02'];

    $this->actingAs($owner)
        ->postJson(generationUrl($property), generationInput($type, [...$base, ...$override]))
        ->assertJsonValidationErrors($field);

    expect(Room::query()->where('property_id', $property->id)->count())->toBe(0);
})->with([
    'room from text' => [['room_from' => 'ab'], 'room_from'],
    'room from list' => [['room_from' => ['01']], 'room_from'],
    'room to text' => [['room_to' => '1e99999999'], 'room_to'],
    'room to huge' => [['room_to' => '99999999999999999999'], 'room_to'],
    'floor text' => [['floor_from' => 'abc'], 'floor_from'],
    'floor list' => [['floor_from' => [1]], 'floor_from'],
    'floors backwards' => [['floor_from' => 3], 'floor_to'],
    'rooms backwards' => [['room_from' => '08', 'room_to' => '01'], 'room_to'],
    'floors over the limit' => [['floor_to' => 5, 'room_to' => '50'], 'room_to'],
]);

test('the preview lists the numbers and marks the taken ones without writing', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '102']);
    Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id, 'number' => '103']);
    Room::factory()->create(['number' => '101']);

    $this->actingAs($owner)
        ->postJson(generationUrl($property, 'generate.preview'), generationInput($type, ['list' => '101-103']))
        ->assertOk()
        ->assertExactJson(['rooms' => [
            ['number' => '101', 'group' => null, 'taken' => false],
            ['number' => '102', 'group' => null, 'taken' => true],
            ['number' => '103', 'group' => null, 'taken' => false],
        ]]);

    expect(Room::query()->where('property_id', $property->id)->count())->toBe(2);
});

test('the preview marks floors and refuses bad input', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();

    $this->actingAs($owner)
        ->postJson(generationUrl($property, 'generate.preview'), generationInput($type, [
            'mode' => 'floors',
            'floor_from' => 1,
            'floor_to' => 1,
            'room_from' => '08',
            'room_to' => '08',
        ]))
        ->assertOk()
        ->assertExactJson(['rooms' => [['number' => '108', 'group' => 'Floor 1', 'taken' => false]]]);

    $this->actingAs($owner)
        ->postJson(generationUrl($property, 'generate.preview'), ['mode' => 'list', 'room_type_id' => $type->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('list');
});

test('generating needs rooms.manage', function () {
    $property = RoomTestHelper::property();
    $viewer = RoomTestHelper::viewer($property);
    $type = RoomType::factory()->for($property)->create();

    $this->actingAs($viewer)
        ->post(generationUrl($property), generationInput($type, ['list' => '101']))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->postJson(generationUrl($property, 'generate.preview'), generationInput($type, ['list' => '101']))
        ->assertForbidden();

    expect(Room::query()->count())->toBe(0);
});
