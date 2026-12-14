<?php

declare(strict_types=1);

use App\Actions\NightAudit\UpdateRoomStatuses;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00:00', 'Asia/Kuala_Lumpur'));
});

function overnightAuditStay(Room $room, ?Bed $bed = null, UnitStatus $status = UnitStatus::CheckedIn): ReservationUnit
{
    $factory = ReservationUnit::factory()->for($room->property)->for($room->roomType);
    $factory = match ($status) {
        UnitStatus::CheckedIn => $factory->checkedIn(),
        UnitStatus::CheckedOut => $factory->checkedOut(),
        UnitStatus::Confirmed => $factory,
    };
    $unit = $factory->create([
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-11',
        'adults' => 1,
    ]);
    UnitNight::factory()->for($unit)->create([
        'date' => '2026-06-10',
        'room_id' => $bed === null ? $room->id : null,
        'bed_id' => $bed?->id,
    ]);

    return $unit;
}

test('only the occupied room on the audit night changes, preserving housekeeping work and history on replay', function (): void {
    $setup = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $setup['property'];
    $staff = PropertyTestHelper::addStaff($property);
    $room = $setup['room101'];
    $unit = overnightAuditStay($room);
    $unit->update(['departure_date' => '2026-06-12']);
    UnitNight::factory()->for($unit)->for($setup['room102'])->create(['date' => '2026-06-11']);
    $other = FrontDeskTestHelper::setupProperty('2026-06-10');
    overnightAuditStay($other['room101']);

    $room->status()->update([
        'status' => HousekeepingStatus::Inspected,
        'assigned_to' => $staff->id,
        'last_changed_by' => $staff->id,
        'last_changed_at' => now()->subHour(),
        'is_priority' => true,
        'needs_maintenance' => true,
        'do_not_disturb_on' => '2026-06-10',
        'remark' => 'Extra linen',
    ]);
    $cleaning = RoomCleaning::factory()->for($property)->for($room)->create([
        'date' => '2026-06-10', 'housekeeper_id' => $staff->id, 'created_by' => $staff->id,
    ]);
    $action = app(UpdateRoomStatuses::class);
    expect($action($property, $setup['businessDate']->date))->toBe(1);

    $status = $room->status()->sole();
    expect($status->status)->toBe(HousekeepingStatus::Dirty)
        ->and($status->last_changed_by)->toBeNull()
        ->and($status->last_changed_at->equalTo(now()))->toBeTrue()
        ->and($status->assigned_to)->toBe($staff->id)
        ->and($status->is_priority)->toBeTrue()
        ->and($status->needs_maintenance)->toBeTrue()
        ->and($status->do_not_disturb_on->toDateString())->toBe('2026-06-10')
        ->and($status->remark)->toBe('Extra linen');
    expect($cleaning->fresh()->finished_at)->toBeNull();
    expect($setup['room102']->status()->sole()->status)->toBe(HousekeepingStatus::Clean);
    expect($other['room101']->status()->sole()->status)->toBe(HousekeepingStatus::Clean);

    $activities = Activity::query()->where('property_id', $property->id)->count();
    $this->travel(1)->minute();
    expect($action($property, $setup['businessDate']->date))->toBe(0);
    expect($status->fresh()->getAttributes())->toBe($status->getAttributes());
    expect(Activity::query()->where('property_id', $property->id)->count())->toBe($activities);
});

test('retained checkout nights and unarrived reservations do not dirty cleaned rooms', function (): void {
    $setup = FrontDeskTestHelper::setupProperty('2026-06-10');
    overnightAuditStay($setup['room101'], status: UnitStatus::CheckedOut);
    overnightAuditStay($setup['room102'], status: UnitStatus::Confirmed);

    expect(app(UpdateRoomStatuses::class)($setup['property'], $setup['businessDate']->date))->toBe(0);
    expect($setup['room101']->status()->sole()->status)->toBe(HousekeepingStatus::Clean);
    expect($setup['room102']->status()->sole()->status)->toBe(HousekeepingStatus::Clean);
});

test('only active blocks covering the audit date protect occupied rooms and entire dorms', function (): void {
    $setup = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $setup['property'];
    $dorm = Room::factory()->for($property)->for(RoomType::factory()->for($property)->bed())->create();
    $bed = Bed::factory()->for($dorm)->create();
    overnightAuditStay($dorm, $bed);
    overnightAuditStay($setup['room101']);
    overnightAuditStay($setup['room102']);
    $block = RoomBlock::factory()->for($property)->state([
        'starts_on' => '2026-06-09', 'ends_on' => '2026-06-10',
    ]);
    $block->for($dorm)->create();
    $block->for($setup['room101'])->create();
    $block->for($setup['room102'])->completed()->create();
    $block->for($setup['room102'])->create(['starts_on' => '2026-06-11', 'ends_on' => '2026-06-11']);

    expect(app(UpdateRoomStatuses::class)($property, $setup['businessDate']->date))->toBe(1);
    expect($setup['room101']->status()->sole()->status)->toBe(HousekeepingStatus::Clean);
    expect($setup['room102']->status()->sole()->status)->toBe(HousekeepingStatus::Dirty);
    expect($dorm->status()->sole()->status)->toBe(HousekeepingStatus::Clean);
    expect($bed->status()->sole()->status)->toBe(HousekeepingStatus::Clean);
});

test('a dorm counts once and only occupied unblocked bunks change, even when its summary is already dirty', function (): void {
    $setup = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $setup['property'];
    $staff = PropertyTestHelper::addStaff($property);
    $dorm = Room::factory()->for($property)->for(RoomType::factory()->for($property)->bed())->create();
    [$first, $second, $blocked, $vacant] = Bed::factory()->for($dorm)->count(4)->create();
    overnightAuditStay($dorm, $first);
    overnightAuditStay($dorm, $second);
    overnightAuditStay($dorm, $blocked);
    $second->status()->update(['status' => HousekeepingStatus::Inspected, 'last_changed_by' => $staff->id]);
    RoomBlock::factory()->for($property)->for($dorm)->for($blocked)->create([
        'starts_on' => '2026-06-10', 'ends_on' => '2026-06-10',
    ]);

    $action = app(UpdateRoomStatuses::class);
    $date = $setup['businessDate']->date;
    expect($action($property, $date))->toBe(1);
    expect($first->status()->sole()->status)->toBe(HousekeepingStatus::Dirty);
    expect($second->status()->sole()->status)->toBe(HousekeepingStatus::Dirty);
    expect($second->status()->sole()->last_changed_by)->toBeNull();
    expect($blocked->status()->sole()->status)->toBe(HousekeepingStatus::Clean);
    expect($vacant->status()->sole()->status)->toBe(HousekeepingStatus::Clean);
    expect($dorm->status()->sole()->status)->toBe(HousekeepingStatus::Dirty);

    $this->travel(1)->minute();
    $first->status()->update(['status' => HousekeepingStatus::Clean]);
    $second->status()->update(['last_changed_by' => $staff->id]);
    $dorm->status()->update(['last_changed_by' => $staff->id]);
    $summary = $dorm->status()->sole();
    $alreadyDirty = $second->status()->sole();
    $this->travel(1)->minute();
    expect($action($property, $date))->toBe(0);
    expect($first->status()->sole()->status)->toBe(HousekeepingStatus::Dirty);
    expect($alreadyDirty->fresh()->getAttributes())->toBe($alreadyDirty->getAttributes());
    expect($summary->fresh()->getAttributes())->toBe($summary->getAttributes());
});
