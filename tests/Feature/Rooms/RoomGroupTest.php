<?php

declare(strict_types=1);

use App\Actions\Rooms\DeleteRoomGroup;
use App\Actions\Rooms\ReorderRoomGroups;
use App\Actions\Rooms\UpdateRoomGroup;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\RoomTestHelper;

test('a room group is created last, trimmed, and logged with its property', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    RoomGroup::factory()->for($property)->create(['name' => 'Lobby', 'position' => 3]);
    RoomGroup::factory()->create(['name' => 'Lobby', 'position' => 9]);

    $this->actingAs($owner)
        ->post(route('rooms.room-groups.store', ['property' => $property->code]), ['name' => '  Left wing  '])
        ->assertRedirect(route('rooms.rooms.index', ['property' => $property->code]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Left wing created.']);

    $group = RoomGroup::query()->where('property_id', $property->id)->where('name', 'Left wing')->sole();

    expect($group->position)->toBe(4)
        ->and(Activity::query()->where('event', 'room_group.created')->sole()->property_id)->toBe($property->id);
});

test('a group name is required, is text, and is unique per property ignoring case', function (mixed $name) {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    RoomGroup::factory()->for($property)->create(['name' => 'Floor 1']);

    $this->actingAs($owner)
        ->postJson(route('rooms.room-groups.store', ['property' => $property->code]), ['name' => $name])
        ->assertJsonValidationErrors('name');

    expect($property->roomGroups()->count())->toBe(1);
})->with([
    'empty' => [''], 'blank' => ['   '], 'list' => [['Floor 2']], 'null' => [null], 'too long' => [str_repeat('a', 101)],
    'taken ignoring case' => ['floor 1'],
]);

test('another property may use the same group name, and the database still refuses a duplicate', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    RoomGroup::factory()->create(['name' => 'Floor 1']);

    $this->actingAs($owner)->post(route('rooms.room-groups.store', ['property' => $property->code]), ['name' => 'Floor 1'])->assertSessionHasNoErrors();

    expect(fn () => RoomGroup::factory()->for($property)->create(['name' => 'FLOOR 1']))->toThrow(QueryException::class)
        ->and(fn () => RoomGroup::factory()->for($property)->create(['name' => ' Padded ']))->toThrow(QueryException::class);
});

test('renaming a group confirms the new name and a save without a change logs nothing', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $group = RoomGroup::factory()->for($property)->create(['name' => 'Floor 1']);
    $url = route('rooms.room-groups.update', ['property' => $property->code, 'roomGroup' => $group->id]);

    $this->actingAs($owner)
        ->put($url, ['name' => 'Ground floor'])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ground floor saved.']);

    expect($group->refresh()->name)->toBe('Ground floor');

    $this->actingAs($owner)->put($url, ['name' => 'Ground floor'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->put($url, ['name' => 'ground FLOOR'])->assertSessionHasNoErrors();

    $logs = Activity::query()->where('event', 'room_group.updated')->get();

    expect($logs)->toHaveCount(2)
        ->and($logs->every(fn (Activity $activity): bool => $activity->property_id === $property->id))->toBeTrue();
});

test('a rename to a name another group uses is a field error and changes nothing', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $group = RoomGroup::factory()->for($property)->create(['name' => 'Floor 1']);
    RoomGroup::factory()->for($property)->create(['name' => 'Floor 2']);

    $this->actingAs($owner)
        ->putJson(route('rooms.room-groups.update', ['property' => $property->code, 'roomGroup' => $group->id]), ['name' => 'floor 2'])
        ->assertJsonValidationErrors('name');

    expect($group->refresh()->name)->toBe('Floor 1');
});

test('reordering groups needs exactly the property groups and a stale list is refused', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $a = RoomGroup::factory()->for($property)->create(['name' => 'A', 'position' => 1]);
    $b = RoomGroup::factory()->for($property)->create(['name' => 'B', 'position' => 2]);
    $theirs = RoomGroup::factory()->create(['position' => 1]);
    $url = route('rooms.room-groups.reorder', ['property' => $property->code]);

    $this->actingAs($owner)->put($url, ['order' => [$b->id, $a->id]])->assertRedirect(route('rooms.rooms.index', ['property' => $property->code]));

    expect($a->refresh()->position)->toBe(2)->and($b->refresh()->position)->toBe(1);

    $this->actingAs($owner)->put($url, ['order' => [$a->id, $theirs->id]])->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->actingAs($owner)->put($url, ['order' => [$a->id]])->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($a->refresh()->position)->toBe(2)
        ->and($theirs->refresh()->position)->toBe(1)
        ->and(Activity::query()->where('event', 'room_group.reordered')->count())->toBe(1);
});

test('a group with active rooms cannot be deleted, and deleting one leaves its archived rooms ungrouped', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $roomType = RoomType::factory()->for($property)->create();
    $group = RoomGroup::factory()->for($property)->create(['name' => 'Floor 1']);
    $room = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'room_group_id' => $group->id]);
    $url = route('rooms.room-groups.destroy', ['property' => $property->code, 'roomGroup' => $group->id]);

    $this->actingAs($owner)
        ->delete($url)
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'error',
            'message' => 'Floor 1 still has active rooms. Move them to another group or archive them first.',
        ]);

    expect(RoomGroup::query()->whereKey($group->id)->exists())->toBeTrue();

    $room->forceFill(['archived_at' => now()])->save();

    $this->actingAs($owner)
        ->delete($url)
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Floor 1 deleted.']);

    expect(RoomGroup::query()->whereKey($group->id)->exists())->toBeFalse()
        ->and($room->refresh()->room_group_id)->toBeNull()
        ->and(Activity::query()->where('event', 'room_group.deleted')->sole()->property_id)->toBe($property->id);
});

test('the database clears the group of archived rooms when a group is deleted', function () {
    $property = RoomTestHelper::property();
    $roomType = RoomType::factory()->for($property)->create();
    $group = RoomGroup::factory()->for($property)->create();
    $room = Room::factory()->for($property)->archived()->create(['room_type_id' => $roomType->id, 'room_group_id' => $group->id]);

    DB::table('room_groups')->where('id', $group->id)->delete();

    expect($room->refresh()->room_group_id)->toBeNull();
});

test('the group Actions refuse a group with active rooms, a stale order and a group of another property', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $roomType = RoomType::factory()->for($property)->create();
    $group = RoomGroup::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'room_group_id' => $group->id]);
    $otherGroup = RoomGroup::factory()->create();

    expect(fn () => app(DeleteRoomGroup::class)($property, $owner, $group))->toThrow(ActionRefused::class);
    expect(fn () => app(ReorderRoomGroups::class)($property, $owner, []))->toThrow(ActionRefused::class);
    expect(fn () => app(UpdateRoomGroup::class)($property, $owner, $otherGroup, ['name' => 'X']))->toThrow(ModelNotFoundException::class);
});

test('group routes need rooms.manage, and another property group answers 404', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $viewer = RoomTestHelper::viewer($property);
    $group = RoomGroup::factory()->for($property)->create(['name' => 'Floor 1']);
    $theirs = RoomGroup::factory()->create(['name' => 'Theirs']);

    $this->actingAs($viewer)->post(route('rooms.room-groups.store', ['property' => $property->code]), ['name' => 'New'])->assertForbidden();
    $this->actingAs($viewer)->put(route('rooms.room-groups.update', ['property' => $property->code, 'roomGroup' => $group->id]), ['name' => 'New'])->assertForbidden();
    $this->actingAs($viewer)->put(route('rooms.room-groups.reorder', ['property' => $property->code]), ['order' => [$group->id]])->assertForbidden();
    $this->actingAs($viewer)->delete(route('rooms.room-groups.destroy', ['property' => $property->code, 'roomGroup' => $group->id]))->assertForbidden();

    $this->actingAs($owner)->put(route('rooms.room-groups.update', ['property' => $property->code, 'roomGroup' => $theirs->id]), ['name' => 'Mine'])->assertNotFound();
    $this->actingAs($owner)->delete(route('rooms.room-groups.destroy', ['property' => $property->code, 'roomGroup' => $theirs->id]))->assertNotFound();

    expect($group->refresh()->name)->toBe('Floor 1')
        ->and($theirs->refresh()->name)->toBe('Theirs');
});
