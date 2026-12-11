<?php

declare(strict_types=1);

use App\Actions\Rooms\ArchiveRoom;
use App\Actions\Rooms\CreateRoom;
use App\Actions\Rooms\ReorderRooms;
use App\Actions\Rooms\UpdateRoom;
use App\Exceptions\ActionRefused;
use App\Features\BedRoomTypes;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\RoomTestHelper;

/**
 * @return array<string, mixed>
 */
function roomInput(RoomType $roomType, array $overrides = []): array
{
    return array_merge(['number' => '101', 'room_type_id' => $roomType->id], $overrides);
}

function roomsIndex(Property $property): string
{
    return route('rooms.rooms.index', ['property' => $property->code]);
}

function roomUrl(Property $property, string $name, Room $room): string
{
    return route('rooms.rooms.'.$name, ['property' => $property->code, 'room' => $room->id]);
}

test('the page lists the property rooms, groups and room types only, archived rooms last', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create(['name' => 'Standard', 'position' => 1]);
    RoomType::factory()->for($property)->archived()->create(['name' => 'Old', 'position' => 2]);
    $group = RoomGroup::factory()->for($property)->create(['name' => 'Floor 1']);
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'room_group_id' => $group->id, 'number' => '101', 'position' => 2]);
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '100', 'position' => 1]);
    Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id, 'number' => '099', 'position' => 3]);
    Room::factory()->create(['number' => '999']);

    $this->actingAs($owner)
        ->get(roomsIndex($property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms/rooms/index')
            ->has('rooms', 3)
            ->where('rooms.0.number', '100')
            ->where('rooms.1.room_group_id', $group->id)
            ->where('rooms.2.number', '099')
            ->where('rooms.2.archived', true)
            ->has('groups', 1)
            ->where('groups.0.name', 'Floor 1')
            ->has('roomTypes', 2)
            ->where('roomTypes.0.name', 'Standard')
            ->where('canManage', true)
            ->where('bedsOn', false));
});

test('the page uses the same number of queries with 2 rooms and with 20', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    RoomGroup::factory()->for($property)->create();
    Room::factory()->for($property)->count(2)->sequence(['position' => 1], ['position' => 2])->create(['room_type_id' => $type->id]);

    $this->actingAs($owner)->get(roomsIndex($property))->assertOk();

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($owner)->get(roomsIndex($property))->assertOk();
    $twoRows = count(DB::getQueryLog());

    Room::factory()->for($property)->count(18)->sequence(...array_map(
        static fn (int $position): array => ['position' => $position],
        range(3, 20),
    ))->create(['room_type_id' => $type->id]);

    DB::flushQueryLog();
    $this->actingAs($owner)->get(roomsIndex($property))->assertOk();
    $twentyRows = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($twentyRows)->toBe($twoRows);
});

test('creating a room puts it last, trims the number, upper-cases the print label and logs the property', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $group = RoomGroup::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'position' => 4]);

    $this->actingAs($owner)
        ->post(route('rooms.rooms.store', ['property' => $property->code]), roomInput($type, [
            'number' => ' 201A ', 'room_group_id' => $group->id, 'print_label' => '1king+twin',
        ]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Room 201A created.']);

    $room = Room::query()->where('number', '201A')->sole();

    expect($room->property_id)->toBe($property->id)
        ->and($room->room_group_id)->toBe($group->id)
        ->and($room->position)->toBe(5)
        ->and($room->print_label)->toBe('1KING+TWIN')
        ->and(Activity::query()->where('event', 'room.created')->sole()->property_id)->toBe($property->id);
});

test('every room field is a field error for bad input, never a 500', function (mixed $value, string $field) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);

    $this->actingAs($owner)
        ->postJson(route('rooms.rooms.store', ['property' => $property->code]), roomInput($type, [$field => $value]))
        ->assertJsonValidationErrors($field);

    expect(Room::query()->where('property_id', $property->id)->count())->toBe(1);
})->with([
    'number empty' => ['', 'number'],
    'number blank' => ['   ', 'number'],
    'number list' => [['101'], 'number'],
    'number too long' => [str_repeat('a', 31), 'number'],
    'number taken' => ['101', 'number'],
    'type list' => [['x'], 'room_type_id'],
    'type text' => ['abc', 'room_type_id'],
    'type exponent' => ['1e99999999', 'room_type_id'],
    'type huge' => ['99999999999999999999', 'room_type_id'],
    'print label list' => [['x'], 'print_label'],
    'print label too long' => [str_repeat('A', 13), 'print_label'],
    'group list' => [['x'], 'room_group_id'],
    'group text' => ['abc', 'room_group_id'],
    'group huge' => ['99999999999999999999', 'room_group_id'],
]);

test('two rooms cannot share a number, ignoring case, in the room form', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => 'A1']);

    $this->actingAs($owner)
        ->postJson(route('rooms.rooms.store', ['property' => $property->code]), roomInput($type, ['number' => 'a1']))
        ->assertJsonValidationErrors('number');

    expect(Room::query()->where('property_id', $property->id)->count())->toBe(1);
});

test('a list where text belongs leaves the saved optional text alone', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101', 'print_label' => 'KEEP']);

    $this->actingAs($owner)
        ->putJson(roomUrl($property, 'update', $room), roomInput($type, ['print_label' => ['x'], 'number' => '101']))
        ->assertJsonValidationErrors('print_label');

    expect($room->refresh()->print_label)->toBe('KEEP');
});

test('a room may keep an archived type but cannot move to one, and a type of another property is refused', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $archived = RoomType::factory()->for($property)->archived()->create();
    $active = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $archived->id, 'number' => '101']);
    $url = roomUrl($property, 'update', $room);

    $this->actingAs($owner)->putJson($url, roomInput($archived, ['number' => '102']))->assertRedirect();
    expect($room->refresh()->number)->toBe('102');

    $this->actingAs($owner)->putJson($url, roomInput($active, ['number' => '102']))->assertRedirect();
    expect($room->refresh()->room_type_id)->toBe($active->id);

    $this->actingAs($owner)
        ->putJson($url, roomInput($archived, ['number' => '102']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('room_type_id');
    $this->actingAs($owner)->putJson($url, roomInput(RoomType::factory()->create(), ['number' => '102']))->assertJsonValidationErrors('room_type_id');

    expect($room->refresh()->room_type_id)->toBe($active->id);
});

test('a room group of another property is refused', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $theirs = RoomGroup::factory()->create();

    $this->actingAs($owner)
        ->postJson(route('rooms.rooms.store', ['property' => $property->code]), roomInput($type, ['room_group_id' => $theirs->id]))
        ->assertJsonValidationErrors('room_group_id');

    expect(Room::query()->count())->toBe(0);
});

test('the database refuses two active rooms with the same number', function () {
    $property = RoomTestHelper::property();
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => 'A1']);

    expect(fn () => Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => 'a1']))
        ->toThrow(QueryException::class);
});

test('the database refuses a blank number, a type or group of another property and a lower case print label', function () {
    $property = RoomTestHelper::property();
    $type = RoomType::factory()->for($property)->create();

    expect(fn () => Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => ' ']))
        ->toThrow(QueryException::class)
        ->and(fn () => Room::factory()->for($property)->create(['room_type_id' => RoomType::factory()->create()->id]))
        ->toThrow(QueryException::class)
        ->and(fn () => Room::factory()->for($property)->create(['room_type_id' => $type->id, 'print_label' => 'king']))
        ->toThrow(QueryException::class);
});

test('the database refuses a group of another property on a room', function () {
    $property = RoomTestHelper::property();
    $type = RoomType::factory()->for($property)->create();

    expect(fn () => Room::factory()->for($property)->create([
        'room_type_id' => $type->id,
        'room_group_id' => RoomGroup::factory()->create()->id,
    ]))->toThrow(QueryException::class);
});

test('an archived room frees its number and refuses edits', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id, 'number' => '101']);

    $this->actingAs($owner)
        ->post(route('rooms.rooms.store', ['property' => $property->code]), roomInput($type, ['number' => '101']))
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->put(roomUrl($property, 'update', $room), roomInput($type, ['number' => '102']))
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'error',
            'message' => 'Room 101 is archived. Restore it before editing.',
        ]);

    expect($room->refresh()->number)->toBe('101')
        ->and(Room::query()->where('property_id', $property->id)->count())->toBe(2);
});

test('a room save without a change writes no activity log, and a rename confirms the new number', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);
    $url = roomUrl($property, 'update', $room);

    $this->actingAs($owner)
        ->put($url, roomInput($type, ['number' => '102']))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Room 102 saved.']);

    $this->actingAs($owner)->put($url, roomInput($type, ['number' => '102']))->assertSessionHasNoErrors();

    expect(Activity::query()->where('event', 'room.updated')->count())->toBe(1);
});

test('archiving and restoring a room, and a restore is refused when an active room has the number', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);

    $this->actingAs($owner)->post(roomUrl($property, 'archive', $room))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Room 101 archived.']);
    expect($room->refresh()->archived_at)->not->toBeNull();

    $this->actingAs($owner)->post(roomUrl($property, 'archive', $room))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Room 101 is already archived. Refresh the room list.']);

    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);

    $this->actingAs($owner)->post(roomUrl($property, 'restore', $room))
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'error',
            'message' => 'Room 101 cannot be restored. Another active room uses the same number.',
        ]);

    expect($room->refresh()->archived_at)->not->toBeNull();
});

test('restoring puts the room last and logs the property', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'position' => 7]);
    $room = Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id, 'number' => '101', 'position' => 2]);

    $this->actingAs($owner)->post(roomUrl($property, 'restore', $room))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Room 101 restored.']);

    expect($room->refresh()->archived_at)->toBeNull()
        ->and($room->position)->toBe(8)
        ->and(Activity::query()->where('event', 'room.restored')->sole()->property_id)->toBe($property->id);
});

test('reordering takes exactly the active rooms and refuses a stale list', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    [$a, $b, $c] = Room::factory()->for($property)->count(3)->sequence(
        ['number' => '101', 'position' => 1],
        ['number' => '102', 'position' => 2],
        ['number' => '103', 'position' => 3],
    )->create(['room_type_id' => $type->id]);
    $archived = Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id, 'number' => '100', 'position' => 4]);
    $url = route('rooms.rooms.reorder', ['property' => $property->code]);

    $this->actingAs($owner)
        ->from(roomsIndex($property))
        ->put($url, ['order' => [$c->id, $a->id, $b->id]])
        ->assertRedirect(roomsIndex($property));

    expect($property->rooms()->active()->ordered()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);

    $this->actingAs($owner)->put($url, ['order' => [$a->id, $b->id]])->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->actingAs($owner)->put($url, ['order' => [$c->id, $a->id, $b->id, $archived->id]])->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($property->rooms()->active()->ordered()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id])
        ->and(Activity::query()->where('event', 'room.reordered')->count())->toBe(1);
});

test('an order with text keys is a field error', function (array $order) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);

    $this->actingAs($owner)
        ->putJson(route('rooms.rooms.reorder', ['property' => $property->code]), ['order' => $order])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('order');

    expect($room->refresh()->position)->toBe(0);
})->with([
    'text keys' => [['x' => 1, 'y' => 2]],
]);

test('an order that is not a list is a field error, never a 500', function (mixed $order) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);

    $this->actingAs($owner)
        ->putJson(route('rooms.rooms.reorder', ['property' => $property->code]), ['order' => $order])
        ->assertUnprocessable();
})->with([
    'list in the list' => [[[1]]],
    'text' => ['101'],
    'map' => [['a' => ['b' => 1]]],
]);

test('the room Actions refuse an archived room, a foreign type and a stale order', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $archived = Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id]);
    $theirs = Room::factory()->create();

    expect(fn () => app(UpdateRoom::class)($owner, $archived, ['number' => '200']))
        ->toThrow(ActionRefused::class);

    expect(fn () => app(ArchiveRoom::class)($property, $owner, $theirs))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => app(ReorderRooms::class)($property, $owner, [$theirs->id]))
        ->toThrow(ActionRefused::class);
});

test('a racing duplicate number becomes a clear refusal', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);

    expect(fn () => app(CreateRoom::class)($property, $owner, ['number' => '101', 'room_type_id' => $type->id]))
        ->toThrow(ActionRefused::class);
});

test('reading needs rooms.view and changing needs rooms.manage, and another property answers 404', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $viewer = RoomTestHelper::viewer($property);
    $frontDesk = RoomTestHelper::frontDesk($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);
    $theirs = Room::factory()->create(['number' => '999']);

    $this->actingAs($viewer)->get(roomsIndex($property))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($viewer)->post(route('rooms.rooms.store', ['property' => $property->code]), roomInput($type))->assertForbidden();
    $this->actingAs($viewer)->put(roomUrl($property, 'update', $room), roomInput($type))->assertForbidden();
    $this->actingAs($viewer)->put(route('rooms.rooms.reorder', ['property' => $property->code]), ['order' => [$room->id]])->assertForbidden();
    $this->actingAs($viewer)->post(roomUrl($property, 'archive', $room))->assertForbidden();
    $this->actingAs($viewer)->post(roomUrl($property, 'restore', $room))->assertForbidden();

    $this->actingAs($frontDesk)->get(roomsIndex($property))->assertForbidden();

    $this->actingAs($owner)->put(roomUrl($property, 'update', $theirs), roomInput($type, ['number' => 'X']))->assertNotFound();
    $this->actingAs($owner)->post(roomUrl($property, 'archive', $theirs))->assertNotFound();
    $this->actingAs($owner)->get(route('rooms.rooms.index', ['property' => RoomTestHelper::property()->code]))->assertNotFound();

    expect($theirs->refresh()->number)->toBe('999')->and($theirs->archived_at)->toBeNull();
});

test('route ids accept digits only, so text and huge ids answer 404', function (string $id) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);

    $this->actingAs($owner)
        ->post(route('rooms.rooms.archive', ['property' => $property->code, 'room' => $id]))
        ->assertNotFound();
})->with(['text' => ['abc'], 'huge' => ['99999999999999999999']]);

test('sell unit is locked once the room type has any room, archived rooms included', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create(['name' => 'Standard']);
    $url = route('rooms.room-types.update', ['property' => $property->code, 'roomType' => $type->id]);
    $payload = [
        'name' => 'Standard', 'sell_unit' => 'bed', 'max_adults' => 1, 'max_children' => 0, 'base_occupancy' => 1,
    ];

    Feature::for($property)->activate(BedRoomTypes::class);

    $this->actingAs($owner)->put($url, $payload)->assertSessionHasNoErrors();
    expect($type->refresh()->sell_unit->value)->toBe('bed');

    Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id]);

    $this->actingAs($owner)->putJson($url, [...$payload, 'sell_unit' => 'room'])->assertJsonValidationErrors('sell_unit');
    $this->actingAs($owner)->put($url, [...$payload, 'max_adults' => 2])->assertSessionHasNoErrors();

    expect($type->refresh()->sell_unit->value)->toBe('bed');
});
