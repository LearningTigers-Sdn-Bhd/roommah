<?php

declare(strict_types=1);

use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use App\Services\Rooms\RoomBlockConflicts;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\RoomTestHelper;

/**
 * @param  array<string, mixed>  $overrides
 */
function rawBlock(Property $property, Room $room, array $overrides = []): void
{
    DB::transaction(function () use ($property, $room, $overrides): void {
        DB::table('room_blocks')->insert([
            'property_id' => $property->id,
            'room_id' => $room->id,
            'bed_id' => null,
            'reason' => 'maintenance',
            'starts_on' => '2026-10-20',
            'ends_on' => '2026-10-22',
            'notes' => null,
            'created_by' => User::query()->value('id'),
            'completed_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
            ...$overrides,
        ]);
    });
}

/**
 * @return array{0: Property, 1: Room, 2: Bed, 3: Bed}
 */
function rawBlockState(): array
{
    $property = RoomTestHelper::property();
    $room = Room::factory()->for($property)->create();
    $a = Bed::factory()->for($room)->create(['label' => 'A1']);
    $b = Bed::factory()->for($room)->create(['label' => 'A2']);

    User::factory()->create();

    return [$property, $room, $a, $b];
}

test('the database refuses two open blocks over the same room', function () {
    [$property, $room] = rawBlockState();
    rawBlock($property, $room);

    try {
        rawBlock($property, $room, ['starts_on' => '2026-10-22', 'ends_on' => '2026-10-24']);
        $this->fail('The database accepted overlapping room blocks.');
    } catch (QueryException $exception) {
        expect(RoomBlockConflicts::isOverlap($exception))->toBeTrue();
    }

    expect(RoomBlock::query()->count())->toBe(1);
});

test('the database refuses a whole-room block over a bed block and a bed block over a whole-room block', function () {
    [$property, $room, $a] = rawBlockState();

    rawBlock($property, $room, ['bed_id' => $a->id]);
    expect(fn () => rawBlock($property, $room))->toThrow(QueryException::class);

    DB::table('room_blocks')->delete();
    rawBlock($property, $room);
    expect(fn () => rawBlock($property, $room, ['bed_id' => $a->id]))->toThrow(QueryException::class);
});

test('the database refuses two blocks on the same bed but allows two different beds', function () {
    [$property, $room, $a, $b] = rawBlockState();

    rawBlock($property, $room, ['bed_id' => $a->id]);
    expect(fn () => rawBlock($property, $room, ['bed_id' => $a->id]))->toThrow(QueryException::class);

    rawBlock($property, $room, ['bed_id' => $b->id, 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22']);

    expect(RoomBlock::query()->count())->toBe(2);
});

test('back-to-back blocks and a completed block over the same nights are allowed', function () {
    [$property, $room] = rawBlockState();

    rawBlock($property, $room, ['starts_on' => '2026-10-20', 'ends_on' => '2026-10-21']);
    rawBlock($property, $room, ['starts_on' => '2026-10-22', 'ends_on' => '2026-10-23']);
    rawBlock($property, $room, ['starts_on' => '2026-10-20', 'ends_on' => '2026-10-21', 'completed_at' => now()]);

    expect(RoomBlock::query()->count())->toBe(3);
});

test('a bed from another room and a room from another property are refused by the composite keys', function () {
    [$property, $room] = rawBlockState();
    $otherRoom = Room::factory()->for($property)->create();
    $otherBed = Bed::factory()->for($otherRoom)->create();
    $otherPropertyRoom = Room::factory()->create();

    expect(fn () => rawBlock($property, $room, ['bed_id' => $otherBed->id]))->toThrow(QueryException::class);
    expect(fn () => rawBlock(Property::factory()->create(), $room))->toThrow(QueryException::class);
    expect(fn () => rawBlock($property, $otherPropertyRoom))->toThrow(QueryException::class);
});

test('the date, reason and note checks match the enum and the form', function () {
    [$property, $room] = rawBlockState();

    expect(fn () => rawBlock($property, $room, ['reason' => 'party']))->toThrow(QueryException::class);
    expect(fn () => rawBlock($property, $room, ['starts_on' => '2026-10-22', 'ends_on' => '2026-10-20']))->toThrow(QueryException::class);
    expect(fn () => rawBlock($property, $room, ['starts_on' => '2026-10-20', 'ends_on' => '2027-10-20']))->toThrow(QueryException::class);
    expect(fn () => rawBlock($property, $room, ['reason' => 'other', 'notes' => null]))->toThrow(QueryException::class);
    expect(fn () => rawBlock($property, $room, ['reason' => 'other', 'notes' => '  ']))->toThrow(QueryException::class);
});

test('a block may cover 365 nights and not 366', function () {
    [$property, $room] = rawBlockState();

    rawBlock($property, $room, ['starts_on' => '2026-10-20', 'ends_on' => '2027-10-19']);

    expect(RoomBlock::query()->count())->toBe(1);
    expect(fn () => rawBlock($property, $room, ['starts_on' => '2026-10-20', 'ends_on' => '2027-10-20']))->toThrow(QueryException::class);
});
