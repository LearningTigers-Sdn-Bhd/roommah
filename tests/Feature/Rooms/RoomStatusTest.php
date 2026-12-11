<?php

declare(strict_types=1);

use App\Actions\Rooms\CreateBed;
use App\Actions\Rooms\CreateRoom;
use App\Actions\Rooms\GenerateBeds;
use App\Actions\Rooms\GenerateRooms;
use App\Actions\Rooms\UpdateRoomStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Features\BedRoomTypes;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\RoomTestHelper;

/**
 * @return array{0: Property, 1: User, 2: RoomType}
 */
function statusDorm(): array
{
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    Feature::for($property)->activate(BedRoomTypes::class);
    $type = RoomType::factory()->for($property)->bed()->create();

    return [$property, $owner, $type];
}

test('creating a room gives it exactly one clean status row', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();

    $room = app(CreateRoom::class)($property, $owner, ['number' => '101', 'room_type_id' => $type->id]);

    $status = RoomStatus::query()->where('room_id', $room->id)->sole();

    expect($status->status)->toBe(HousekeepingStatus::Clean)
        ->and($status->last_changed_by)->toBeNull()
        ->and(RoomStatus::query()->count())->toBe(1);
});

test('generating rooms gives every one a clean status row in one insert', function () {
    [$property, $owner, $type] = statusDorm();

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $created = app(GenerateRooms::class)($property, $owner, $type, null, [
        ['number' => '101', 'group' => null],
        ['number' => '102', 'group' => null],
        ['number' => '103', 'group' => null],
    ]);

    expect($created)->toBe(3)
        ->and(RoomStatus::query()->whereIn('room_id', Room::query()->pluck('id'))->count())->toBe(3)
        ->and(RoomStatus::query()->where('status', HousekeepingStatus::Clean->value)->count())->toBe(3)
        ->and($queries)->toBeLessThan(20);
});

test('creating and generating beds gives each one exactly one clean status row', function () {
    [$property, $owner, $type] = statusDorm();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);

    $bed = app(CreateBed::class)($property, $owner, $room, ['label' => 'A1']);

    expect(BedStatus::query()->where('bed_id', $bed->id)->sole()->status)->toBe(HousekeepingStatus::Clean);

    $created = app(GenerateBeds::class)($property, $owner, [$room->id], 3);

    expect($created)->toBe(3)
        ->and(BedStatus::query()->count())->toBe(4)
        ->and(BedStatus::query()->where('status', HousekeepingStatus::Clean->value)->count())->toBe(4)
        ->and(BedStatus::query()->whereIn('bed_id', Bed::query()->pluck('id'))->count())->toBe(4);
});

test('the database allows one status per room and refuses an unknown status', function () {
    $room = Room::factory()->create();

    expect(fn () => DB::transaction(fn () => DB::table('room_statuses')->insert(['room_id' => $room->id, 'status' => 'clean'])))
        ->toThrow(QueryException::class);

    $other = Room::factory()->create();

    expect(fn () => DB::transaction(fn () => DB::table('room_statuses')->where('room_id', $other->id)->update(['status' => 'shiny'])))
        ->toThrow(QueryException::class);
});

test('deleting a room deletes its status, and deleting the changer leaves the status with nobody', function () {
    $actor = User::factory()->create();
    $room = Room::factory()->create();
    $status = RoomStatus::query()->where('room_id', $room->id)->sole();
    $status->forceFill(['last_changed_by' => $actor->id, 'last_changed_at' => now()])->save();

    DB::table('users')->where('id', $actor->id)->delete();

    expect($status->refresh()->last_changed_by)->toBeNull();

    $bed = Bed::factory()->for($room)->create();
    DB::table('beds')->where('id', $bed->id)->delete();

    expect(BedStatus::query()->where('bed_id', $bed->id)->exists())->toBeFalse();

    DB::table('rooms')->where('id', $room->id)->delete();

    expect(RoomStatus::query()->where('room_id', $room->id)->exists())->toBeFalse();
});

test('a status change logs the state it left and entered, and saving the same state logs nothing', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = Room::factory()->for($property)->create();
    $action = app(UpdateRoomStatus::class);

    $action($owner, $room, HousekeepingStatus::Dirty);

    $activity = Activity::query()->where('event', 'room_status.changed')->sole();
    $status = RoomStatus::query()->where('room_id', $room->id)->sole();

    expect($status->status)->toBe(HousekeepingStatus::Dirty)
        ->and($status->last_changed_by)->toBe($owner->id)
        ->and($status->last_changed_at)->not->toBeNull()
        ->and($activity->property_id)->toBe($property->id)
        ->and($activity->properties->get('from'))->toBe('clean')
        ->and($activity->properties->get('to'))->toBe('dirty');

    $changedAt = $status->last_changed_at;

    $action($owner, $room, HousekeepingStatus::Dirty);

    expect(Activity::query()->where('event', 'room_status.changed')->count())->toBe(1)
        ->and($status->refresh()->last_changed_at->equalTo($changedAt))->toBeTrue();
});

test('the status action may set any state, as ending a block does', function () {
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $room = Room::factory()->for($property)->create();

    app(UpdateRoomStatus::class)($owner, $room, HousekeepingStatus::Dirty);
    app(UpdateRoomStatus::class)($owner, $room, HousekeepingStatus::Clean);

    expect(RoomStatus::query()->where('room_id', $room->id)->sole()->status)->toBe(HousekeepingStatus::Clean);
});

test('housekeeping moves dirty to clean, clean to inspected, and anything to dirty', function () {
    expect(HousekeepingStatus::Dirty->canTransitionTo(HousekeepingStatus::Clean))->toBeTrue()
        ->and(HousekeepingStatus::Dirty->canTransitionTo(HousekeepingStatus::Inspected))->toBeFalse()
        ->and(HousekeepingStatus::Clean->canTransitionTo(HousekeepingStatus::Inspected))->toBeTrue()
        ->and(HousekeepingStatus::Clean->canTransitionTo(HousekeepingStatus::Dirty))->toBeTrue()
        ->and(HousekeepingStatus::Inspected->canTransitionTo(HousekeepingStatus::Dirty))->toBeTrue()
        ->and(HousekeepingStatus::Inspected->canTransitionTo(HousekeepingStatus::Clean))->toBeFalse();
});
