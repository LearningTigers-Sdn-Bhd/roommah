<?php

declare(strict_types=1);

use App\Actions\Rooms\ArchiveBed;
use App\Actions\Rooms\ArchiveRoom;
use App\Actions\Rooms\RestoreBed;
use App\Actions\Rooms\RestoreRoom;
use App\Actions\Rooms\UpdateRoomStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Tests\Support\RoomTestHelper;

/**
 * @return array{0: Property, 1: User, 2: RoomType}
 */
function archiveBlockState(): array
{
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();

    return [$property, $owner, $type];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function archiveBlock(Property $property, Room $room, User $owner, array $attributes): RoomBlock
{
    return RoomBlock::factory()->for($property)->for($room)->create([
        'created_by' => $owner->id,
        ...$attributes,
    ]);
}

test('archiving a room ends its current and upcoming blocks, including those on its beds', function () {
    [$property, $owner, $type] = archiveBlockState();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $bed = Bed::factory()->for($room)->create();
    app(UpdateRoomStatus::class)($owner, $room, HousekeepingStatus::Dirty);

    $current = archiveBlock($property, $room, $owner, ['starts_on' => '2026-10-14', 'ends_on' => '2026-10-15']);
    $upcomingBed = archiveBlock($property, $room, $owner, ['bed_id' => $bed->id, 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22']);
    $past = archiveBlock($property, $room, $owner, ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-02']);
    $completed = archiveBlock($property, $room, $owner, ['starts_on' => '2026-10-05', 'ends_on' => '2026-10-06', 'completed_at' => now()]);

    app(ArchiveRoom::class)($property, $owner, $room);

    expect($room->refresh()->archived_at)->not->toBeNull()
        ->and($current->refresh()->completed_at)->not->toBeNull()
        ->and($current->starts_on->toDateString())->toBe('2026-10-14')
        ->and($upcomingBed->refresh()->completed_at)->not->toBeNull()
        ->and($past->refresh()->completed_at)->toBeNull()
        ->and($completed->refresh()->completed_at)->not->toBeNull()
        ->and(RoomStatus::query()->where('room_id', $room->id)->sole()->status)->toBe(HousekeepingStatus::Dirty);

    app(RestoreRoom::class)($property, $owner, $room->refresh());

    expect($room->refresh()->archived_at)->toBeNull()
        ->and($current->refresh()->completed_at)->not->toBeNull()
        ->and($upcomingBed->refresh()->completed_at)->not->toBeNull();
});

test('archiving a bed ends only that bed’s current and upcoming blocks', function () {
    [$property, $owner, $type] = archiveBlockState();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $a = Bed::factory()->for($room)->create(['label' => 'A1']);
    $b = Bed::factory()->for($room)->create(['label' => 'A2']);

    $bedBlock = archiveBlock($property, $room, $owner, ['bed_id' => $a->id, 'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16']);
    $pastBedBlock = archiveBlock($property, $room, $owner, ['bed_id' => $a->id, 'starts_on' => '2026-10-01', 'ends_on' => '2026-10-02']);
    $upcomingBedBlock = archiveBlock($property, $room, $owner, ['bed_id' => $a->id, 'starts_on' => '2026-10-18', 'ends_on' => '2026-10-19']);
    $otherBedBlock = archiveBlock($property, $room, $owner, ['bed_id' => $b->id, 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22']);
    $wholeRoomBlock = archiveBlock($property, $room, $owner, ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-02']);

    app(ArchiveBed::class)($property, $owner, $room, $a);

    expect($a->refresh()->archived_at)->not->toBeNull()
        ->and($bedBlock->refresh()->completed_at)->not->toBeNull()
        ->and($pastBedBlock->refresh()->completed_at)->toBeNull()
        ->and($upcomingBedBlock->refresh()->completed_at)->not->toBeNull()
        ->and($otherBedBlock->refresh()->completed_at)->toBeNull()
        ->and($wholeRoomBlock->refresh()->completed_at)->toBeNull()
        ->and(RoomStatus::query()->where('room_id', $room->id)->sole()->status)->toBe(HousekeepingStatus::Clean);

    $activity = Activity::query()->where('event', 'bed.archived')->sole();

    expect($activity->property_id)->toBe($property->id)
        ->and($activity->properties->get('ended_blocks'))->toBe(2);

    app(RestoreBed::class)($property, $owner, $room, $a->refresh());

    expect($a->refresh()->archived_at)->toBeNull()
        ->and($bedBlock->refresh()->completed_at)->not->toBeNull()
        ->and($upcomingBedBlock->refresh()->completed_at)->not->toBeNull();
});

test('bulk room archive uses the open business date and logs the number of ended blocks', function () {
    [$property, $owner, $type] = archiveBlockState();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-20']);

    $past = archiveBlock($property, $room, $owner, ['starts_on' => '2026-10-14', 'ends_on' => '2026-10-18']);
    $current = archiveBlock($property, $room, $owner, ['starts_on' => '2026-10-20', 'ends_on' => '2026-10-21']);
    $url = route('rooms.rooms.archive-many', ['property' => $property->code]);

    $this->actingAs(RoomTestHelper::frontDesk($property))->postJson($url, ['room_ids' => [$room->id]])->assertForbidden();
    $this->actingAs($owner)->post($url, ['room_ids' => [$room->id]])->assertRedirect();

    $activity = Activity::query()->where('event', 'room.archived')->sole();

    expect($room->refresh()->archived_at)->not->toBeNull()
        ->and($past->refresh()->completed_at)->toBeNull()
        ->and($current->refresh()->completed_at)->not->toBeNull()
        ->and($activity->property_id)->toBe($property->id)
        ->and($activity->properties->get('ended_blocks'))->toBe(1);
});

test('archiving a room with no blocks leaves it clean and writes the count', function () {
    [$property, $owner, $type] = archiveBlockState();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);

    app(ArchiveRoom::class)($property, $owner, $room);

    expect(Activity::query()->where('event', 'room.archived')->sole()->properties->get('ended_blocks'))->toBe(0)
        ->and(RoomBlock::query()->count())->toBe(0)
        ->and(RoomStatus::query()->where('room_id', $room->id)->sole()->status)->toBe(HousekeepingStatus::Clean);
});
