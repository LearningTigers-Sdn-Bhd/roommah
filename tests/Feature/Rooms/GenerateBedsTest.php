<?php

declare(strict_types=1);

use App\Features\BedRoomTypes;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Rooms\BedLabelGenerator;
use Laravel\Pennant\Feature;
use Tests\Support\RoomTestHelper;

test('labels use one letter per room and continue after Z', function () {
    $generator = new BedLabelGenerator;

    expect($generator->labels('A', 3))->toBe(['A1', 'A2', 'A3'])
        ->and($generator->labels('B', 2))->toBe(['B1', 'B2'])
        ->and($generator->labels('A', 0))->toBe([])
        ->and(array_map($generator->letter(...), [0, 25, 26, 27, 51, 52]))->toBe(['A', 'Z', 'AA', 'AB', 'AZ', 'BA']);
});

test('the next number continues after the highest label with that prefix', function () {
    $generator = new BedLabelGenerator;

    expect($generator->nextNumber('A', []))->toBe(1)
        ->and($generator->nextNumber('A', ['A1', 'a4', 'B7', 'A-2', 'Top']))->toBe(5)
        ->and($generator->nextNumber('B', ['A1', 'B7']))->toBe(8)
        ->and($generator->nextNumber('Bunk.', ['Bunk.3']))->toBe(4)
        ->and($generator->labels('A', 2, 5))->toBe(['A5', 'A6']);
});

test('bulk generate gives every dorm room without beds its own letter', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    Feature::for($property)->activate(BedRoomTypes::class);
    $first = Room::factory()->for($property)->create(['room_type_id' => RoomType::factory()->for($property)->bed()->create()->id, 'position' => 1]);
    $second = Room::factory()->for($property)->create(['room_type_id' => RoomType::factory()->for($property)->bed()->create()->id, 'position' => 2]);
    $third = Room::factory()->for($property)->create(['room_type_id' => RoomType::factory()->for($property)->bed()->create()->id, 'position' => 3]);
    Bed::factory()->for($third)->create(['label' => 'C1']);

    $this->actingAs($owner)
        ->post(route('rooms.rooms.beds.generate', ['property' => $property->code]), ['count' => 3])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '6 beds added.']);

    $rooms = Room::query()->where('property_id', $property->id)->ordered()->get();

    expect($rooms[0]->beds()->ordered()->pluck('label')->all())->toBe(['A1', 'A2', 'A3'])
        ->and($rooms[1]->beds()->ordered()->pluck('label')->all())->toBe(['B1', 'B2', 'B3'])
        ->and($rooms[2]->beds()->ordered()->pluck('label')->all())->toBe(['C1'])
        ->and(Bed::query()->count())->toBe(7)
        ->and(Activity::query()->where('event', 'bed.generated')->sole()->property_id)->toBe($property->id)
        ->and($rooms[0]->id)->toBe($first->id)
        ->and($rooms[1]->id)->toBe($second->id);
});

test('a picked room keeps its letter, and archived dorm rooms take none', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    Feature::for($property)->activate(BedRoomTypes::class);
    $type = RoomType::factory()->for($property)->bed()->create();
    Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id, 'position' => 1]);
    $second = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'position' => 2]);

    $this->actingAs($owner)
        ->post(route('rooms.rooms.beds.generate', ['property' => $property->code]), ['count' => 2, 'room_ids' => [$second->id]])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '2 beds added.']);

    expect($second->beds()->ordered()->pluck('label')->all())->toBe(['A1', 'A2']);
});

test('adding again continues after the room\'s last number and a prefix replaces the letter', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    Feature::for($property)->activate(BedRoomTypes::class);
    $room = Room::factory()->for($property)->create(['room_type_id' => RoomType::factory()->for($property)->bed()->create()->id]);
    Bed::factory()->for($room)->create(['label' => 'A1', 'position' => 1]);
    Bed::factory()->for($room)->create(['label' => 'Top bunk', 'position' => 2]);
    Bed::factory()->for($room)->archived()->create(['label' => 'A9', 'position' => 3]);
    $url = route('rooms.rooms.beds.generate', ['property' => $property->code]);

    $this->actingAs($owner)->post($url, ['count' => 2, 'prefix' => ' Bunk ', 'room_ids' => [$room->id]])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '2 beds added.']);
    $this->post($url, ['count' => 1, 'prefix' => 'Bunk', 'room_ids' => [$room->id]]);
    $this->post($url, ['count' => 1, 'room_ids' => [$room->id]]);

    expect($room->beds()->active()->ordered()->pluck('label')->all())
        ->toBe(['A1', 'Top bunk', 'Bunk1', 'Bunk2', 'Bunk3', 'A2']);
});

test('bulk generate says so when every dorm room already has beds', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    Feature::for($property)->activate(BedRoomTypes::class);
    $room = Room::factory()->for($property)->create(['room_type_id' => RoomType::factory()->for($property)->bed()->create()->id]);
    Bed::factory()->for($room)->create();

    $this->actingAs($owner)
        ->post(route('rooms.rooms.beds.generate', ['property' => $property->code]), ['count' => 2])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'No beds added. Every dorm room already has beds.']);

    expect(Bed::query()->count())->toBe(1);
});

test('bed generator input refuses bad input as a field error', function (array $overrides, string $field) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    Feature::for($property)->activate(BedRoomTypes::class);
    $dorm = Room::factory()->for($property)->create(['room_type_id' => RoomType::factory()->for($property)->bed()->create()->id]);
    $archived = Room::factory()->for($property)->archived()->create(['room_type_id' => $dorm->room_type_id]);
    $private = Room::factory()->for($property)->create();
    $other = Property::factory()->create();
    $theirs = Room::factory()->for($other)->create(['room_type_id' => RoomType::factory()->for($other)->bed()->create()->id]);

    $values = [
        'archived' => $archived->id,
        'private' => $private->id,
        'theirs' => $theirs->id,
        'dorm' => $dorm->id,
    ];

    $payload = array_map(
        static fn (mixed $value): mixed => $value instanceof Closure ? $value($values) : $value,
        array_merge(['count' => 2, 'room_ids' => [$dorm->id]], $overrides),
    );

    $this->actingAs($owner)
        ->postJson(route('rooms.rooms.beds.generate', ['property' => $property->code]), $payload)
        ->assertJsonValidationErrors($field);

    expect(Bed::query()->count())->toBe(0);
})->with([
    'count required' => [['count' => ''], 'count'],
    'count zero' => [['count' => 0], 'count'],
    'count over the limit' => [['count' => 51], 'count'],
    'count text' => [['count' => 'abc'], 'count'],
    'count exponent' => [['count' => '1e99999999'], 'count'],
    'count huge' => [['count' => '99999999999999999999'], 'count'],
    'count list' => [['count' => [2]], 'count'],
    'prefix list' => [['prefix' => ['A']], 'prefix'],
    'prefix over 10' => [['prefix' => str_repeat('a', 11)], 'prefix'],
    'room ids text key' => [['room_ids' => ['x' => 1]], 'room_ids'],
    'room ids not a list' => [['room_ids' => '101'], 'room_ids'],
    'room id text' => [['room_ids' => ['abc']], 'room_ids.0'],
    'room id exponent' => [['room_ids' => ['1e99999999']], 'room_ids.0'],
    'room id huge' => [['room_ids' => ['99999999999999999999']], 'room_ids.0'],
    'room id duplicate' => [['room_ids' => [1, 1]], 'room_ids.1'],
    'archived room' => [['room_ids' => fn (array $ids): array => [$ids['archived']]], 'room_ids.0'],
    'room that sells rooms' => [['room_ids' => fn (array $ids): array => [$ids['private']]], 'room_ids.0'],
    'room of another property' => [['room_ids' => fn (array $ids): array => [$ids['theirs']]], 'room_ids.0'],
]);
