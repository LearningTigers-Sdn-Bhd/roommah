<?php

declare(strict_types=1);

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\RoomTestHelper;

/**
 * @return array{0: Property, 1: User, 2: RoomType}
 */
function bulkBlockState(): array
{
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();

    return [$property, $owner, $type];
}

function bulkBlockUrl(Property $property, string $name): string
{
    return route('rooms.room-blocks.'.$name, ['property' => $property->code]);
}

/**
 * @param  list<string>  $numbers
 * @return list<Room>
 */
function bulkBlockRooms(Property $property, RoomType $type, array $numbers): array
{
    $rooms = [];

    foreach ($numbers as $index => $number) {
        $rooms[] = Room::factory()->for($property)->create([
            'room_type_id' => $type->id,
            'number' => $number,
            'position' => $index + 1,
        ]);
    }

    return $rooms;
}

/**
 * @param  list<int>  $roomIds
 * @return array<string, mixed>
 */
function bulkBlockPayload(array $roomIds, array $overrides = []): array
{
    return array_merge([
        'room_ids' => $roomIds,
        'bed_id' => null,
        'reason' => 'maintenance',
        'starts_on' => '2026-10-20',
        'ends_on' => '2026-10-22',
        'notes' => null,
    ], $overrides);
}

test('several rooms block in one request, each in its own transaction', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, ['101', '102', '103']);

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'store'), bulkBlockPayload(array_map(fn (Room $room): int => $room->id, $rooms)))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '3 rooms blocked.']);

    expect(RoomBlock::query()->count())->toBe(3)
        ->and(Activity::query()->where('event', 'room_block.created')->count())->toBe(3)
        ->and(Activity::query()->where('event', 'room_block.created')->get()->every(
            fn (Activity $activity): bool => $activity->property_id === $property->id,
        ))->toBeTrue();
});

test('a refused room does not stop the others, and only three refusals are listed', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, ['101', '102', '103', '104', '105', '106']);

    foreach (array_slice($rooms, 1) as $room) {
        RoomBlock::factory()->for($property)->for($room)->create([
            'starts_on' => '2026-10-20',
            'ends_on' => '2026-10-22',
            'created_by' => $owner->id,
        ]);
    }

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'store'), bulkBlockPayload(array_map(fn (Room $room): int => $room->id, $rooms)))
        ->assertSessionHas('inertia.flash_data.toast', fn (array $toast): bool => $toast['type'] === 'info'
            && str_starts_with($toast['message'], '1 room blocked. Room 102 is already blocked')
            && str_ends_with($toast['message'], 'and 2 more.'));

    expect(RoomBlock::query()->count())->toBe(6)
        ->and(RoomBlock::query()->where('room_id', $rooms[0]->id)->count())->toBe(1);
});

test('a bed may be chosen only with exactly one room', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, ['101', '102']);
    $bed = Bed::factory()->for($rooms[0])->create();

    $this->actingAs($owner)
        ->postJson(bulkBlockUrl($property, 'store'), bulkBlockPayload(
            array_map(fn (Room $room): int => $room->id, $rooms),
            ['bed_id' => $bed->id],
        ))
        ->assertJsonValidationErrors('bed_id');

    expect(RoomBlock::query()->count())->toBe(0);
});

test('more than 200 rooms and a room of another property are refused', function () {
    [$property, $owner, $type] = bulkBlockState();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $theirs = Room::factory()->create();

    $this->actingAs($owner)
        ->postJson(bulkBlockUrl($property, 'store'), bulkBlockPayload(range(1, 201)))
        ->assertJsonValidationErrors('room_ids');

    $this->actingAs($owner)
        ->postJson(bulkBlockUrl($property, 'store'), bulkBlockPayload([$room->id, $theirs->id]))
        ->assertNotFound();

    expect(RoomBlock::query()->count())->toBe(0);
});

test('bulk end ends running blocks with one room status', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, ['101', '102']);

    $blocks = collect($rooms)->map(fn (Room $room): RoomBlock => RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14',
        'ends_on' => '2026-10-16',
        'created_by' => $owner->id,
    ]))->all();

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'bulk-end'), [
            'block_ids' => array_map(fn (RoomBlock $block): int => $block->id, $blocks),
            'status' => 'dirty',
        ])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '2 blocks ended.']);

    foreach ($blocks as $block) {
        expect($block->refresh()->completed_at)->not->toBeNull();
    }

    expect(RoomStatus::query()->where('room_id', $blocks[0]->room_id)->sole()->status)->toBe(HousekeepingStatus::Dirty)
        ->and(RoomStatus::query()->where('room_id', $blocks[1]->room_id)->sole()->status)->toBe(HousekeepingStatus::Dirty);
});

test('bulk end lists the blocks that did not start and leaves them open', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, ['101', '102']);
    $running = RoomBlock::factory()->for($property)->for($rooms[0])->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]);
    $upcoming = RoomBlock::factory()->for($property)->for($rooms[1])->create([
        'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'bulk-end'), ['block_ids' => [$running->id, $upcoming->id], 'status' => 'clean'])
        ->assertSessionHas('inertia.flash_data.toast', fn (array $toast): bool => $toast['type'] === 'info'
            && str_contains($toast['message'], '1 block ended.')
            && str_contains($toast['message'], 'Room 102: This block has not started. Cancel it instead.'));

    expect($running->refresh()->completed_at)->not->toBeNull()
        ->and($upcoming->refresh()->completed_at)->toBeNull();
});

test('bulk end needs a status when a whole-room block is among the ids', function () {
    [$property, $owner, $type] = bulkBlockState();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $block = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->postJson(bulkBlockUrl($property, 'bulk-end'), ['block_ids' => [$block->id]])
        ->assertJsonValidationErrors('status');

    expect($block->refresh()->completed_at)->toBeNull();
});

test('a bed block ends without a status and leaves the room status', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, ['101', '102']);
    $bed = Bed::factory()->for($rooms[0])->create();
    $block = RoomBlock::factory()->for($property)->for($rooms[0])->create([
        'bed_id' => $bed->id,
        'starts_on' => '2026-10-14',
        'ends_on' => '2026-10-16',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'bulk-end'), ['block_ids' => [$block->id]])
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    expect($block->refresh()->completed_at)->not->toBeNull()
        ->and(RoomStatus::query()->where('room_id', $rooms[0]->id)->sole()->status)->toBe(HousekeepingStatus::Clean);
});

test('bulk cancel deletes upcoming blocks and lists the started ones', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, ['101', '102', '103']);
    $upcoming = RoomBlock::factory()->for($property)->for($rooms[0])->create([
        'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22', 'created_by' => $owner->id,
    ]);
    $alsoUpcoming = RoomBlock::factory()->for($property)->for($rooms[1])->create([
        'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22', 'created_by' => $owner->id,
    ]);
    $running = RoomBlock::factory()->for($property)->for($rooms[2])->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'bulk-cancel'), [
            'block_ids' => [$upcoming->id, $alsoUpcoming->id, $running->id],
        ])
        ->assertSessionHas('inertia.flash_data.toast', fn (array $toast): bool => $toast['type'] === 'info'
            && str_contains($toast['message'], '2 blocks cancelled.')
            && str_contains($toast['message'], 'Room 103: This block has started. End it instead of cancelling it.'));

    expect(RoomBlock::query()->whereKey($upcoming->id)->exists())->toBeFalse()
        ->and(RoomBlock::query()->whereKey($alsoUpcoming->id)->exists())->toBeFalse()
        ->and($running->refresh()->completed_at)->toBeNull();
});

test('a block id of another property answers 404 and changes nothing', function () {
    [$property, $owner, $type] = bulkBlockState();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $own = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]);
    $upcoming = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22', 'created_by' => $owner->id,
    ]);
    $theirs = RoomBlock::factory()->create();

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'bulk-end'), ['block_ids' => [$own->id, $theirs->id]])
        ->assertNotFound();

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'bulk-cancel'), ['block_ids' => [$upcoming->id, $theirs->id]])
        ->assertNotFound();

    expect($own->refresh()->completed_at)->toBeNull()
        ->and($upcoming->refresh()->completed_at)->toBeNull()
        ->and($theirs->refresh()->completed_at)->toBeNull();
});

test('a bulk end validates all ids in one query, not one per id', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, ['101', '102']);
    $blocks = collect($rooms)->map(fn (Room $room): RoomBlock => RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]))->all();

    $this->actingAs($owner)->postJson(bulkBlockUrl($property, 'bulk-end'), ['block_ids' => [$blocks[0]->id]])->assertInvalid('status');

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($owner)->postJson(bulkBlockUrl($property, 'bulk-end'), ['block_ids' => [$blocks[0]->id, $blocks[1]->id]])->assertInvalid('status');
    $two = count(DB::getQueryLog());

    $extra = collect(range(3, 20))->map(fn (int $position): RoomBlock => RoomBlock::factory()->for($property)->for(
        Room::factory()->for($property)->create(['room_type_id' => $type->id, 'position' => $position]),
    )->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]))->all();

    DB::flushQueryLog();
    $this->actingAs($owner)->postJson(bulkBlockUrl($property, 'bulk-end'), [
        'block_ids' => [$blocks[0]->id, $blocks[1]->id, ...array_map(fn (RoomBlock $block): int => $block->id, $extra)],
    ])->assertInvalid('status');
    $twenty = count(DB::getQueryLog());

    expect($twenty)->toBe($two);
});

test('duplicate and malformed ids are field errors before loading the selection', function () {
    [$property, $owner, $type] = bulkBlockState();
    [$room] = bulkBlockRooms($property, $type, ['101']);
    $block = RoomBlock::factory()->for($property)->for($room)->create(['created_by' => $owner->id]);

    $this->actingAs($owner)
        ->postJson(bulkBlockUrl($property, 'store'), bulkBlockPayload([$room->id, $room->id]))
        ->assertJsonValidationErrors(['room_ids.0', 'room_ids.1']);

    $this->postJson(bulkBlockUrl($property, 'store'), bulkBlockPayload([true]))
        ->assertJsonValidationErrors('room_ids.0');

    foreach ([true, null, ['x'], '1e99999999', 99999999999999999999, "1\0x", str_repeat('é', 40)] as $value) {
        $this->postJson(bulkBlockUrl($property, 'bulk-cancel'), ['block_ids' => [$block->id, $value]])
            ->assertJsonValidationErrors('block_ids.1');
    }

    $this->postJson(bulkBlockUrl($property, 'bulk-cancel'), ['block_ids' => [$block->id, $block->id]])
        ->assertJsonValidationErrors(['block_ids.0', 'block_ids.1']);

    expect($block->fresh())->not->toBeNull();
});

test('a batch can create and cancel 200 blocks', function () {
    [$property, $owner, $type] = bulkBlockState();
    $rooms = bulkBlockRooms($property, $type, array_map(strval(...), range(1, 200)));

    $this->actingAs($owner)
        ->post(bulkBlockUrl($property, 'store'), bulkBlockPayload(array_map(fn (Room $room): int => $room->id, $rooms)))
        ->assertSessionHas('inertia.flash_data.toast.message', '200 rooms blocked.');

    $ids = $property->roomBlocks()->pluck('id')->all();

    expect($ids)->toHaveCount(200);

    $this->post(bulkBlockUrl($property, 'bulk-cancel'), ['block_ids' => $ids])
        ->assertSessionHas('inertia.flash_data.toast.message', '200 blocks cancelled.');

    expect($property->roomBlocks()->count())->toBe(0);
});

test('bulk create validates two rooms and twenty rooms with the same number of queries', function () {
    [$property, $owner, $type] = bulkBlockState();
    $ids = array_map(
        fn (Room $room): int => $room->id,
        bulkBlockRooms($property, $type, array_map(strval(...), range(1, 20))),
    );
    $url = bulkBlockUrl($property, 'store');

    $this->actingAs($owner)->postJson($url, bulkBlockPayload([$ids[0]], ['starts_on' => 'abc']))->assertInvalid('starts_on');

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->postJson($url, bulkBlockPayload(array_slice($ids, 0, 2), ['starts_on' => 'abc']))->assertInvalid('starts_on');
    $two = count(DB::getQueryLog());

    DB::flushQueryLog();
    $this->postJson($url, bulkBlockPayload($ids, ['starts_on' => 'abc']))->assertInvalid('starts_on');
    $twenty = count(DB::getQueryLog());

    expect($twenty)->toBe($two);
});

test('no bad value in a bulk field crashes', function (string $route, string $field) {
    [$property, $owner, $type] = bulkBlockState();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $block = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]);

    $base = $route === 'bulk-end'
        ? ['block_ids' => [$block->id], 'status' => 'clean']
        : ['block_ids' => [$block->id]];

    $bad = [null, 99999999999999999999, ['x'], [['x']], ['x' => 'y'], true, 1.5, '1e99999999', '99999999999999999999', PHP_INT_MAX, -1, "a\nb", "a\0b", str_repeat('é', 40), '1-999999', '0', range(1, 201)];
    $this->actingAs($owner);

    foreach ($bad as $value) {
        $payload = $field === 'block_ids'
            ? [...$base, 'block_ids' => $value]
            : [...$base, 'status' => $value];

        $response = $this->postJson(bulkBlockUrl($property, $route), $payload);

        expect($response->getStatusCode())->toBeLessThan(500, $field.': '.json_encode($value).' '.$response->exception?->getMessage());
    }
})->with([
    'bulk end ids' => ['bulk-end', 'block_ids'],
    'bulk end status' => ['bulk-end', 'status'],
    'bulk cancel ids' => ['bulk-cancel', 'block_ids'],
]);
