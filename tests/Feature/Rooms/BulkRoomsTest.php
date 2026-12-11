<?php

declare(strict_types=1);

use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Tests\Support\RoomTestHelper;

function bulkUrl(Property $property, string $name): string
{
    return route('rooms.rooms.'.$name, ['property' => $property->code]);
}

test('the ticked rooms change type and each change is logged with its property', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $standard = RoomType::factory()->for($property)->create(['name' => 'Standard']);
    $deluxe = RoomType::factory()->for($property)->create(['name' => 'Deluxe']);
    $first = Room::factory()->for($property)->create(['room_type_id' => $standard->id, 'number' => '101', 'position' => 1]);
    $second = Room::factory()->for($property)->create(['room_type_id' => $standard->id, 'number' => '102', 'position' => 2]);

    $this->actingAs($owner)
        ->post(bulkUrl($property, 'change-type'), ['room_type_id' => $deluxe->id, 'room_ids' => [$second->id, $first->id]])
        ->assertRedirect(bulkUrl($property, 'index'))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '2 rooms changed.']);

    expect($first->refresh()->room_type_id)->toBe($deluxe->id)
        ->and($second->refresh()->room_type_id)->toBe($deluxe->id)
        ->and(Activity::query()->where('event', 'room.updated')->get()->every(
            fn (Activity $activity): bool => $activity->property_id === $property->id,
        ))->toBeTrue();
});

test('a refused room is listed, the others still change, and a room already of the type is silent', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $standard = RoomType::factory()->for($property)->create(['name' => 'Standard']);
    $deluxe = RoomType::factory()->for($property)->create(['name' => 'Deluxe']);
    $passes = Room::factory()->for($property)->create(['room_type_id' => $standard->id, 'number' => '101', 'position' => 1]);
    $archived = Room::factory()->for($property)->archived()->create(['room_type_id' => $standard->id, 'number' => '102', 'position' => 2]);
    $same = Room::factory()->for($property)->create(['room_type_id' => $deluxe->id, 'number' => '103', 'position' => 3]);

    $this->actingAs($owner)
        ->post(bulkUrl($property, 'change-type'), ['room_type_id' => $deluxe->id, 'room_ids' => [$archived->id, $passes->id, $same->id]])
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'info',
            'message' => '1 room changed. Room 102 is already archived.',
        ]);

    expect($passes->refresh()->room_type_id)->toBe($deluxe->id)
        ->and($archived->refresh()->room_type_id)->toBe($standard->id)
        ->and(Activity::query()->where('event', 'room.updated')->count())->toBe(1);
});

test('nothing changed says so, and only 3 refusals are listed before the count', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $standard = RoomType::factory()->for($property)->create(['name' => 'Standard']);
    $deluxe = RoomType::factory()->for($property)->create(['name' => 'Deluxe']);
    $same = Room::factory()->for($property)->create(['room_type_id' => $deluxe->id, 'number' => '100', 'position' => 1]);

    $this->actingAs($owner)
        ->post(bulkUrl($property, 'change-type'), ['room_type_id' => $deluxe->id, 'room_ids' => [$same->id]])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'info', 'message' => 'No rooms changed.']);

    $archived = collect(['101', '102', '103', '104', '105'])->map(
        fn (string $number, int $position): Room => Room::factory()->for($property)->archived()->create([
            'room_type_id' => $standard->id,
            'number' => $number,
            'position' => $position + 2,
        ]),
    )->all();

    $this->actingAs($owner)
        ->post(bulkUrl($property, 'change-type'), ['room_type_id' => $deluxe->id, 'room_ids' => array_map(fn (Room $room): int => $room->id, $archived)])
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'error',
            'message' => 'No rooms changed. Room 101 is already archived. Room 102 is already archived. Room 103 is already archived. and 2 more.',
        ]);

    expect(Activity::query()->where('event', 'room.updated')->count())->toBe(0);
});

test('a room id outside the property answers 404 and changes nothing', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $standard = RoomType::factory()->for($property)->create();
    $deluxe = RoomType::factory()->for($property)->create();
    $own = Room::factory()->for($property)->create(['room_type_id' => $standard->id, 'number' => '101']);
    $theirs = Room::factory()->create();

    $this->actingAs($owner)
        ->post(bulkUrl($property, 'change-type'), ['room_type_id' => $deluxe->id, 'room_ids' => [$own->id, $theirs->id]])
        ->assertNotFound();

    $this->actingAs($owner)
        ->post(bulkUrl($property, 'archive-many'), ['room_ids' => [$own->id, $theirs->id]])
        ->assertNotFound();

    expect($own->refresh()->room_type_id)->toBe($standard->id)
        ->and($own->archived_at)->toBeNull()
        ->and($theirs->refresh()->archived_at)->toBeNull();
});

test('the target room type must be an active type of the property', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $standard = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $standard->id, 'number' => '101']);
    $archived = RoomType::factory()->for($property)->archived()->create();
    $theirs = RoomType::factory()->create();

    $this->actingAs($owner)
        ->postJson(bulkUrl($property, 'change-type'), ['room_type_id' => $archived->id, 'room_ids' => [$room->id]])
        ->assertJsonValidationErrors('room_type_id');
    $this->actingAs($owner)
        ->postJson(bulkUrl($property, 'change-type'), ['room_type_id' => $theirs->id, 'room_ids' => [$room->id]])
        ->assertJsonValidationErrors('room_type_id');

    expect($room->refresh()->room_type_id)->toBe($standard->id);
});

test('every bulk field refuses bad input as a field error, never a 500', function (string $route, array $payload, string $field) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);

    $this->actingAs($owner)
        ->postJson(bulkUrl($property, $route), array_merge(['room_ids' => [$room->id], 'room_type_id' => $type->id], $payload))
        ->assertJsonValidationErrors($field);

    expect($room->refresh()->archived_at)->toBeNull();
})->with([
    'room_type text' => ['change-type', ['room_type_id' => 'abc'], 'room_type_id'],
    'room_type list' => ['change-type', ['room_type_id' => [1]], 'room_type_id'],
    'room_type exponent' => ['change-type', ['room_type_id' => '1e99999999'], 'room_type_id'],
    'room_type huge' => ['change-type', ['room_type_id' => '99999999999999999999'], 'room_type_id'],
    'room ids text key' => ['change-type', ['room_ids' => ['x' => 1]], 'room_ids'],
    'room ids null' => ['change-type', ['room_ids' => null], 'room_ids'],
    'room ids not a list' => ['change-type', ['room_ids' => '101'], 'room_ids'],
    'room id text' => ['archive-many', ['room_ids' => ['abc']], 'room_ids.0'],
    'room id list' => ['archive-many', ['room_ids' => [[1]]], 'room_ids.0'],
    'room id exponent' => ['archive-many', ['room_ids' => ['1e99999999']], 'room_ids.0'],
    'room id huge' => ['archive-many', ['room_ids' => ['99999999999999999999']], 'room_ids.0'],
    'room ids duplicate' => ['archive-many', ['room_ids' => [1, 1]], 'room_ids.1'],
    'more than 200' => ['archive-many', ['room_ids' => range(1, 201)], 'room_ids'],
]);

test('the ticked rooms are archived and an already archived one is listed', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $first = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101', 'position' => 1]);
    $second = Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id, 'number' => '102', 'position' => 2]);

    $this->actingAs($owner)
        ->post(bulkUrl($property, 'archive-many'), ['room_ids' => [$first->id, $second->id]])
        ->assertRedirect(bulkUrl($property, 'index'))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'info', 'message' => '1 room archived. Room 102 is already archived. Refresh the room list.']);

    expect($first->refresh()->archived_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'room.archived')->sole()->property_id)->toBe($property->id);
});

test('bulk actions need rooms.manage', function () {
    $property = RoomTestHelper::property();
    $viewer = RoomTestHelper::viewer($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);

    $this->actingAs($viewer)
        ->post(bulkUrl($property, 'change-type'), ['room_type_id' => $type->id, 'room_ids' => [$room->id]])
        ->assertForbidden();
    $this->actingAs($viewer)
        ->post(bulkUrl($property, 'archive-many'), ['room_ids' => [$room->id]])
        ->assertForbidden();

    expect($room->refresh()->archived_at)->toBeNull();
});
