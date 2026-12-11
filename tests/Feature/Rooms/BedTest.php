<?php

declare(strict_types=1);

use App\Features\BedRoomTypes;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Illuminate\Database\QueryException;
use Laravel\Pennant\Feature;
use Tests\Support\RoomTestHelper;

function dormRoom(Property $property, array $attributes = []): Room
{
    Feature::for($property)->activate(BedRoomTypes::class);

    return Room::factory()->for($property)->create([
        'room_type_id' => RoomType::factory()->for($property)->bed()->create()->id,
        ...$attributes,
    ]);
}

function bedIndex(Property $property): string
{
    return route('rooms.rooms.index', ['property' => $property->code]);
}

function bedRoomUrl(Property $property, string $name, Room $room): string
{
    return route('rooms.rooms.'.$name, ['property' => $property->code, 'room' => $room->id]);
}

function bedChangeTypeUrl(Property $property): string
{
    return route('rooms.rooms.change-type', ['property' => $property->code]);
}

function bedUrl(Property $property, string $name, Room $room, ?Bed $bed = null): string
{
    $parameters = ['property' => $property->code, 'room' => $room->id];

    if ($bed instanceof Bed) {
        $parameters['bed'] = $bed->id;
    }

    return route('rooms.rooms.'.$name, $parameters);
}

test('the page lists the property beds only, in order, with each dorm room letter', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $first = dormRoom($property, ['number' => 'D1', 'position' => 1]);
    $second = dormRoom($property, ['number' => 'D2', 'position' => 2]);
    Bed::factory()->for($second)->create(['label' => 'B1', 'position' => 2]);
    Bed::factory()->for($second)->create(['label' => 'B2', 'position' => 1]);
    Bed::factory()->create(['label' => 'Z9']);
    Room::factory()->for($property)->create(['number' => '101']);

    $this->actingAs($owner)
        ->get(bedIndex($property))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('rooms/rooms/index')
            ->has('beds', 2)
            ->where('beds.0.label', 'B2')
            ->where('beds.1.room_id', $second->id)
            ->where('bedPrefixes', [$first->id => 'A', $second->id => 'B'])
            ->where('generateLimit', 200)
            ->where('bedLimit', 50));
});

test('owners add a bed to a dorm room, trimmed, last, and logged with its property', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    Bed::factory()->for($room)->create(['position' => 4]);

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.store', $room), ['label' => ' A1 '])
        ->assertRedirect(bedIndex($property))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Bed A1 created.']);

    $bed = Bed::query()->where('label', 'A1')->sole();

    expect($bed->room_id)->toBe($room->id)
        ->and($bed->position)->toBe(5)
        ->and(Activity::query()->where('event', 'bed.created')->sole()->property_id)->toBe($property->id);
});

test('a room whose type sells rooms, and an archived room, cannot take a bed', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    Feature::for($property)->activate(BedRoomTypes::class);
    $private = Room::factory()->for($property)->create(['number' => '101']);
    $archived = dormRoom($property, ['number' => 'D1', 'archived_at' => now()]);

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.store', $private), ['label' => 'A1'])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.store', $archived), ['label' => 'A1'])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect(Bed::query()->count())->toBe(0);
});

test('every bed label field refuses bad input as a field error and never clears a saved label', function (mixed $label) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    Bed::factory()->for($room)->create(['label' => 'A1']);
    $bed = Bed::factory()->for($room)->create(['label' => 'KEEP']);

    $this->actingAs($owner)
        ->postJson(bedUrl($property, 'beds.store', $room), ['label' => $label])
        ->assertJsonValidationErrors('label');

    $this->actingAs($owner)
        ->putJson(bedUrl($property, 'beds.update', $room, $bed), ['label' => $label])
        ->assertJsonValidationErrors('label');

    expect($bed->refresh()->label)->toBe('KEEP')
        ->and(Bed::query()->where('room_id', $room->id)->count())->toBe(2);
})->with([
    'empty' => [''],
    'blank' => ['   '],
    'null' => [null],
    'list' => [['A2']],
    'too long' => [str_repeat('a', 31)],
    'taken ignoring case' => ['a1'],
]);

test('a bed label may be reused only when the earlier bed is archived or in another room', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    Bed::factory()->for($room)->archived()->create(['label' => 'A1']);
    Bed::factory()->for(dormRoom($property))->create(['label' => 'A2']);

    $this->actingAs($owner)->post(bedUrl($property, 'beds.store', $room), ['label' => 'A1'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(bedUrl($property, 'beds.store', $room), ['label' => 'A2'])->assertSessionHasNoErrors();

    expect($room->beds()->active()->count())->toBe(2);

    expect(fn () => Bed::factory()->for($room)->create(['label' => 'a1']))
        ->toThrow(QueryException::class)
        ->and(fn () => Bed::factory()->for($room)->create(['label' => ' ']))
        ->toThrow(QueryException::class);
});

test('renaming a bed confirms the new label, and a save without a change logs nothing', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    $bed = Bed::factory()->for($room)->create(['label' => 'A1']);
    $url = bedUrl($property, 'beds.update', $room, $bed);

    $this->actingAs($owner)
        ->put($url, ['label' => 'Top A1'])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Bed Top A1 saved.']);

    $this->actingAs($owner)->put($url, ['label' => 'Top A1'])->assertSessionHasNoErrors();

    expect($bed->refresh()->label)->toBe('Top A1')
        ->and(Activity::query()->where('event', 'bed.updated')->count())->toBe(1);
});

test('an archived bed refuses a rename', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    $bed = Bed::factory()->for($room)->archived()->create(['label' => 'A1']);

    $this->actingAs($owner)
        ->put(bedUrl($property, 'beds.update', $room, $bed), ['label' => 'B1'])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Bed A1 is archived. Restore it before editing.']);

    expect($bed->refresh()->label)->toBe('A1');
});

test('archiving and restoring a bed, and a restore refused while the label is taken', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    $bed = Bed::factory()->for($room)->create(['label' => 'A1', 'position' => 1]);

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.archive', $room, $bed))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Bed A1 archived.']);
    expect($bed->refresh()->archived_at)->not->toBeNull();

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.archive', $room, $bed))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Bed A1 is already archived. Refresh the bed list.']);

    Bed::factory()->for($room)->create(['label' => 'A1']);

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.restore', $room, $bed))
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'error',
            'message' => 'Bed A1 cannot be restored. Another active bed in the room uses the same label.',
        ]);

    expect($bed->refresh()->archived_at)->not->toBeNull();

    Bed::query()->where('room_id', $room->id)->where('label', 'A1')->whereKeyNot($bed->id)->update(['archived_at' => now()]);

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.restore', $room, $bed))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Bed A1 restored.']);

    expect($bed->refresh()->archived_at)->toBeNull()
        ->and($bed->position)->toBe(2)
        ->and(Activity::query()->where('event', 'bed.restored')->sole()->property_id)->toBe($property->id);
});

test('a bed cannot be restored while its room is archived', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property, ['archived_at' => now()]);
    $bed = Bed::factory()->for($room)->archived()->create(['label' => 'A1']);

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.restore', $room, $bed))
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'error',
            'message' => 'Room '.$room->number.' is archived. Restore it before restoring a bed.',
        ]);

    expect($bed->refresh()->archived_at)->not->toBeNull();
});

test('archiving a room leaves its beds alone', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    $bed = Bed::factory()->for($room)->create();

    $this->actingAs($owner)->post(bedRoomUrl($property, 'archive', $room));

    expect($bed->refresh()->archived_at)->toBeNull();
});

test('every bed route answers 404 while the bed feature is off', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    $bed = Bed::factory()->for($room)->create(['label' => 'A1']);

    Feature::for($property)->deactivate(BedRoomTypes::class);

    $this->actingAs($owner)->post(bedUrl($property, 'beds.store', $room), ['label' => 'A2'])->assertNotFound();

    $viewer = RoomTestHelper::viewer($property);
    $this->actingAs($viewer)->post(bedUrl($property, 'beds.store', $room), ['label' => 'A2'])->assertNotFound();
    $this->put(bedUrl($property, 'beds.update', $room, $bed), ['label' => 'B1'])->assertNotFound();
    $this->post(bedUrl($property, 'beds.archive', $room, $bed))->assertNotFound();
    $this->post(bedUrl($property, 'beds.restore', $room, $bed))->assertNotFound();
    $this->post(route('rooms.rooms.beds.generate', ['property' => $property->code]), ['count' => 2])->assertNotFound();

    expect($bed->refresh()->label)->toBe('A1');
});

test('beds need rooms.manage, and another property bed answers 404', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $viewer = RoomTestHelper::viewer($property);
    $room = dormRoom($property);
    $bed = Bed::factory()->for($room)->create(['label' => 'A1']);
    $theirs = Bed::factory()->for(dormRoom(Property::factory()->create()))->create(['label' => 'Z1']);

    $this->actingAs($viewer)->post(bedUrl($property, 'beds.store', $room), ['label' => 'A2'])->assertForbidden();
    $this->actingAs($viewer)->put(bedUrl($property, 'beds.update', $room, $bed), ['label' => 'A2'])->assertForbidden();
    $this->actingAs($viewer)->post(bedUrl($property, 'beds.archive', $room, $bed))->assertForbidden();
    $this->actingAs($viewer)->post(bedUrl($property, 'beds.restore', $room, $bed))->assertForbidden();
    $this->actingAs($viewer)->post(route('rooms.rooms.beds.generate', ['property' => $property->code]), ['count' => 1])->assertForbidden();

    $this->actingAs($owner)->put(bedUrl($property, 'beds.update', $room, $theirs), ['label' => 'X'])->assertNotFound();
    $this->actingAs($owner)->post(bedUrl($property, 'beds.archive', $room, $theirs))->assertNotFound();
    $this->actingAs($owner)->put(bedUrl($property, 'beds.update', $room, $bed), ['label' => 'A1 ', 'x' => 1])->assertSessionHasNoErrors();

    expect($theirs->refresh()->archived_at)->toBeNull()
        ->and($theirs->label)->toBe('Z1');
});

test('a bed id in another room of the same property answers 404', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);
    $other = dormRoom($property);
    $bed = Bed::factory()->for($other)->create(['label' => 'A1']);

    $this->actingAs($owner)
        ->put(bedUrl($property, 'beds.update', $room, $bed), ['label' => 'X1'])
        ->assertNotFound();

    $this->actingAs($owner)
        ->post(bedUrl($property, 'beds.archive', $room, $bed))
        ->assertNotFound();

    expect($bed->refresh()->label)->toBe('A1')->and($bed->archived_at)->toBeNull();
});

test('bed route ids accept digits only', function (string $id) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property);

    $this->actingAs($owner)
        ->post(route('rooms.rooms.beds.update', ['property' => $property->code, 'room' => $room->id, 'bed' => $id]), ['label' => 'A1'])
        ->assertNotFound();
})->with(['text' => ['abc'], 'huge' => ['99999999999999999999']]);

test('a room with any bed, archived ones too, cannot move to a type that sells rooms', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property, ['number' => '201']);
    Bed::factory()->for($room)->archived()->create(['label' => 'A1']);
    $private = RoomType::factory()->for($property)->create(['name' => 'Private']);
    $otherDorm = RoomType::factory()->for($property)->bed()->create(['name' => 'Other dorm']);
    $url = bedRoomUrl($property, 'update', $room);

    $this->actingAs($owner)
        ->putJson($url, ['number' => '201', 'room_type_id' => $private->id])
        ->assertJsonValidationErrors(['room_type_id' => 'Room 201 has beds. Choose a room type that sells beds.']);

    expect($room->refresh()->room_type_id)->not->toBe($private->id);

    $this->actingAs($owner)
        ->putJson($url, ['number' => '201', 'room_type_id' => $otherDorm->id])
        ->assertSessionHasNoErrors();

    expect($room->refresh()->room_type_id)->toBe($otherDorm->id);
});

test('the bulk change refuses a room with beds moving into a type that sells rooms', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = dormRoom($property, ['number' => '201']);
    Bed::factory()->for($room)->create();
    $private = RoomType::factory()->for($property)->create(['name' => 'Private']);

    $this->actingAs($owner)
        ->post(bedChangeTypeUrl($property), ['room_type_id' => $private->id, 'room_ids' => [$room->id]])
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'error',
            'message' => 'No rooms changed. Room 201 has beds.',
        ]);

    expect($room->refresh()->room_type_id)->not->toBe($private->id);
});
