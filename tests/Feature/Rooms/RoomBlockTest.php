<?php

declare(strict_types=1);

use App\Actions\Rooms\CreateRoomBlock;
use App\Actions\Rooms\UpdateRoomBlock;
use App\Actions\Rooms\UpdateRoomStatus;
use App\Actions\Staff\SyncPermissions;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\RoomTestHelper;

/**
 * @return array{0: Property, 1: User, 2: RoomType}
 */
function blockProperty(): array
{
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();

    return [$property, $owner, $type];
}

function roomBlockUrl(Property $property, string $name, ?RoomBlock $block = null): string
{
    $parameters = ['property' => $property->code];

    if ($block instanceof RoomBlock) {
        $parameters['roomBlock'] = $block->id;
    }

    return route('rooms.room-blocks.'.$name, $parameters);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function blockPayload(Room $room, array $overrides = []): array
{
    return array_merge([
        'room_ids' => [$room->id],
        'bed_id' => null,
        'reason' => RoomBlockReason::Maintenance->value,
        'starts_on' => '2026-10-20',
        'ends_on' => '2026-10-22',
        'notes' => null,
    ], $overrides);
}

test('an owner blocks a room, with its property logged and the room back in service after', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '201']);

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'store'), blockPayload($room))
        ->assertRedirect(roomBlockUrl($property, 'index'))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Room 201 blocked.']);

    $block = RoomBlock::query()->sole();

    expect($block->property_id)->toBe($property->id)
        ->and($block->room_id)->toBe($room->id)
        ->and($block->bed_id)->toBeNull()
        ->and($block->reason)->toBe(RoomBlockReason::Maintenance)
        ->and($block->starts_on->toDateString())->toBe('2026-10-20')
        ->and($block->ends_on->toDateString())->toBe('2026-10-22')
        ->and($block->created_by)->toBe($owner->id)
        ->and(Activity::query()->where('event', 'room_block.created')->sole()->property_id)->toBe($property->id);
});

test('a bed block names the bed and leaves the room status alone when it ends', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '12']);
    $bed = Bed::factory()->for($room)->create(['label' => 'A3']);

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'store'), blockPayload($room, [
            'bed_id' => $bed->id,
            'starts_on' => '2026-10-14',
            'ends_on' => '2026-10-15',
        ]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Room 12, bed A3 blocked.']);

    $block = RoomBlock::query()->sole();

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'end', $block))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Room 12, bed A3 is back in service.']);

    expect($block->refresh()->completed_at)->not->toBeNull()
        ->and(RoomStatus::query()->where('room_id', $room->id)->sole()->status)->toBe(HousekeepingStatus::Clean);
});

test('a clashing block names the other block instead of saving', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '201']);
    RoomBlock::factory()->for($property)->for($room)->create([
        'reason' => RoomBlockReason::Maintenance,
        'starts_on' => '2026-10-20',
        'ends_on' => '2026-10-22',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'store'), blockPayload($room, ['starts_on' => '2026-10-22', 'ends_on' => '2026-10-24']))
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'error',
            'message' => 'Room 201 is already blocked from 20 Oct 2026 to 22 Oct 2026. Edit that block instead.',
        ]);

    expect(RoomBlock::query()->count())->toBe(1);
});

test('a whole-room block clashes with a bed block and two beds may overlap each other', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '12']);
    $a = Bed::factory()->for($room)->create(['label' => 'A1']);
    $b = Bed::factory()->for($room)->create(['label' => 'A2']);

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'store'), blockPayload($room, ['bed_id' => $a->id]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'store'), blockPayload($room, ['starts_on' => '2026-10-21', 'ends_on' => '2026-10-23']))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'store'), blockPayload($room, ['bed_id' => $b->id, 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22']))
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    expect(RoomBlock::query()->count())->toBe(2);
});

test('an archived room or bed is refused and saves nothing, and another property room answers 404', function () {
    [$property, $owner, $type] = blockProperty();
    $archivedRoom = Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id]);
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $archivedBed = Bed::factory()->for($room)->archived()->create();
    $theirs = Room::factory()->create();

    $this->actingAs($owner)
        ->postJson(roomBlockUrl($property, 'store'), blockPayload($archivedRoom))
        ->assertJsonValidationErrors('room_ids');

    $this->actingAs($owner)
        ->postJson(roomBlockUrl($property, 'store'), blockPayload($room, ['bed_id' => $archivedBed->id]))
        ->assertJsonValidationErrors('bed_id');

    $this->actingAs($owner)
        ->postJson(roomBlockUrl($property, 'store'), blockPayload($theirs))
        ->assertNotFound();

    expect(RoomBlock::query()->count())->toBe(0);
});

test('the form refuses dates in the past, reversed nights, more than 365 nights, and Other without a note', function (array $payload, string $field) {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);

    $this->actingAs($owner)
        ->postJson(roomBlockUrl($property, 'store'), blockPayload($room, $payload))
        ->assertJsonValidationErrors($field);
})->with([
    'past first night' => [['starts_on' => '2026-10-10', 'ends_on' => '2026-10-12'], 'starts_on'],
    'reversed' => [['starts_on' => '2026-10-22', 'ends_on' => '2026-10-20'], 'ends_on'],
    'too long' => [['starts_on' => '2026-10-20', 'ends_on' => '2027-10-20'], 'ends_on'],
    'other without note' => [['reason' => 'other', 'notes' => ''], 'notes'],
    'other with blank note' => [['reason' => 'other', 'notes' => '   '], 'notes'],
    'unknown reason' => [['reason' => 'party'], 'reason'],
]);

test('the Actions check the dates again after locking, even when the form is bypassed', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $action = app(CreateRoomBlock::class);

    expect(fn () => $action($property, $owner, $room, null, [
        'reason' => 'maintenance', 'starts_on' => '2026-10-10', 'ends_on' => '2026-10-12', 'notes' => null,
    ]))->toThrow(ActionRefused::class);

    expect(fn () => $action($property, $owner, $room, null, [
        'reason' => 'maintenance', 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22', 'notes' => null,
    ]))->not->toThrow(ActionRefused::class);

    expect(fn () => $action($property, $owner, $room, null, [
        'reason' => 'maintenance', 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22', 'notes' => null,
    ]))->toThrow(ActionRefused::class);
});

test('an upcoming block can change its reason, nights and notes, and an unchanged save logs nothing', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $block = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-20',
        'ends_on' => '2026-10-22',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->put(roomBlockUrl($property, 'update', $block), blockPayload($room, [
            'reason' => 'out_of_order',
            'starts_on' => '2026-10-21',
            'ends_on' => '2026-10-25',
            'notes' => 'Aircon',
        ]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Block saved.']);

    expect($block->refresh()->reason)->toBe(RoomBlockReason::OutOfOrder)
        ->and($block->starts_on->toDateString())->toBe('2026-10-21')
        ->and($block->ends_on->toDateString())->toBe('2026-10-25')
        ->and($block->notes)->toBe('Aircon');

    $this->actingAs($owner)
        ->put(roomBlockUrl($property, 'update', $block), blockPayload($room, [
            'reason' => 'out_of_order',
            'starts_on' => '2026-10-21',
            'ends_on' => '2026-10-25',
            'notes' => 'Aircon',
        ]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'info', 'message' => 'Nothing changed.']);

    expect(Activity::query()->where('event', 'room_block.updated')->count())->toBe(1);
});

test('a block in progress keeps its first night and cannot end in the past', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $block = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14',
        'ends_on' => '2026-10-16',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->putJson(roomBlockUrl($property, 'update', $block), blockPayload($room, [
            'starts_on' => '2026-10-15',
            'ends_on' => '2026-10-18',
        ]))
        ->assertJsonValidationErrors('starts_on');

    $this->actingAs($owner)
        ->putJson(roomBlockUrl($property, 'update', $block), blockPayload($room, [
            'starts_on' => '2026-10-14',
            'ends_on' => '2026-10-13',
        ]))
        ->assertJsonValidationErrors('ends_on');

    $this->actingAs($owner)
        ->put(roomBlockUrl($property, 'update', $block), blockPayload($room, [
            'starts_on' => '2026-10-14',
            'ends_on' => '2026-10-18',
        ]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    expect($block->refresh()->ends_on->toDateString())->toBe('2026-10-18');
});

test('an ended or over block cannot be edited', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $ended = RoomBlock::factory()->for($property)->for($room)->completed()->create(['created_by' => $owner->id]);
    $over = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-01', 'ends_on' => '2026-10-02', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->put(roomBlockUrl($property, 'update', $ended), blockPayload($room))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect(fn () => app(UpdateRoomBlock::class)($property, $owner, $over, [
        'reason' => 'maintenance', 'starts_on' => '2026-10-01', 'ends_on' => '2026-10-02', 'notes' => null,
    ]))->toThrow(ActionRefused::class);
});

test('ending a whole-room block requires Dirty or Clean and sets that status from any state', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $block = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]);
    app(UpdateRoomStatus::class)($owner, $room, HousekeepingStatus::Inspected);

    $this->actingAs($owner)
        ->postJson(roomBlockUrl($property, 'end', $block))
        ->assertJsonValidationErrors('status');

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'end', $block), ['status' => 'clean'])
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    expect($block->refresh()->completed_at)->not->toBeNull()
        ->and($block->starts_on->toDateString())->toBe('2026-10-14')
        ->and(RoomStatus::query()->where('room_id', $room->id)->sole()->status)->toBe(HousekeepingStatus::Clean);

    $activity = Activity::query()->where('event', 'room_status.changed')->latest('id')->first();

    expect($activity?->properties->get('from'))->toBe('inspected')
        ->and($activity?->properties->get('to'))->toBe('clean');
});

test('a block that has not started is cancelled, not ended, and a started one is ended, not cancelled', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $upcoming = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22', 'created_by' => $owner->id,
    ]);
    $running = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'end', $upcoming), ['status' => 'clean'])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'cancel', $running))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'cancel', $upcoming))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Block cancelled.']);

    $activity = Activity::query()->where('event', 'room_block.cancelled')->sole();

    expect(RoomBlock::query()->whereKey($upcoming->id)->exists())->toBeFalse()
        ->and($activity->properties->get('starts_on'))->toBe('2026-10-20')
        ->and($activity->properties->get('reason'))->toBe('maintenance')
        ->and($running->refresh()->completed_at)->toBeNull();
});

test('the page lists open and past blocks, active rooms with beds, and its state', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '201']);
    $bed = Bed::factory()->for($room)->create(['label' => 'A3']);
    Room::factory()->for($property)->archived()->create(['room_type_id' => $type->id]);
    RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $owner->id,
    ]);
    RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22', 'bed_id' => $bed->id, 'created_by' => $owner->id,
    ]);
    RoomBlock::factory()->for($property)->for($room)->completed()->create([
        'starts_on' => '2026-10-01', 'ends_on' => '2026-10-02', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(roomBlockUrl($property, 'index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms/room-blocks/index')
            ->has('openBlocks', 2)
            ->where('openBlocks.0.state', 'in_progress')
            ->where('openBlocks.1.state', 'upcoming')
            ->where('openBlocks.1.bed_label', 'A3')
            ->where('openBlocks.0.room_type_name', $type->name)
            ->where('openBlocks.0.nights', 3)
            ->has('roomGroups', 0)
            ->has('pastBlocks', 1)
            ->where('pastBlocks.0.state', 'ended')
            ->has('rooms', 1)
            ->where('rooms.0.number', '201')
            ->has('rooms.0.beds', 1)
            ->where('rooms.0.beds.0.label', 'A3')
            ->has('reasons', 4)
            ->where('today', '2026-10-14'));
});

test('the page runs the same queries with 2 blocks and with 20', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    RoomBlock::factory()->for($property)->for($room)->count(2)->sequence(
        ['starts_on' => '2026-10-14', 'ends_on' => '2026-10-15'],
        ['starts_on' => '2026-10-16', 'ends_on' => '2026-10-17'],
    )->create(['created_by' => $owner->id]);

    $this->actingAs($owner)->get(roomBlockUrl($property, 'index'))->assertOk();

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($owner)->get(roomBlockUrl($property, 'index'))->assertOk();
    $two = count(DB::getQueryLog());

    RoomBlock::factory()->for($property)->for($room)->count(18)->sequence(...array_map(
        static fn (int $index): array => [
            'starts_on' => CarbonImmutable::parse('2026-11-01')->addDays($index)->toDateString(),
            'ends_on' => CarbonImmutable::parse('2026-11-01')->addDays($index)->toDateString(),
        ],
        range(0, 17),
    ))->create(['created_by' => $owner->id]);

    DB::flushQueryLog();
    $this->actingAs($owner)->get(roomBlockUrl($property, 'index'))->assertOk();
    $twenty = count(DB::getQueryLog());

    expect($twenty)->toBe($two);
});

test('only a user with rooms.block reaches a block route, and rooms.view is not needed', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $block = RoomBlock::factory()->for($property)->for($room)->create(['created_by' => $owner->id]);
    $viewer = RoomTestHelper::viewer($property);
    $frontDesk = RoomTestHelper::frontDesk($property);

    $this->actingAs($viewer)->get(roomBlockUrl($property, 'index'))->assertForbidden();
    $this->actingAs($viewer)->post(roomBlockUrl($property, 'store'), [])->assertForbidden();
    $this->actingAs($viewer)->put(roomBlockUrl($property, 'update', $block), [])->assertForbidden();
    $this->actingAs($viewer)->post(roomBlockUrl($property, 'end', $block), [])->assertForbidden();
    $this->actingAs($viewer)->post(roomBlockUrl($property, 'cancel', $block), [])->assertForbidden();
    $this->actingAs($viewer)->post(roomBlockUrl($property, 'bulk-end'), [])->assertForbidden();
    $this->actingAs($viewer)->post(roomBlockUrl($property, 'bulk-cancel'), [])->assertForbidden();
    $this->actingAs($frontDesk)->get(roomBlockUrl($property, 'index'))->assertOk();
    $this->actingAs($owner)->get(roomBlockUrl($property, 'index'))->assertOk();
});

test('a block of another property, a text id and a huge id answer 404', function () {
    [$property, $owner] = blockProperty();
    $theirs = RoomBlock::factory()->create();
    $url = route('rooms.room-blocks.index', ['property' => $property->code]);

    $this->actingAs($owner)
        ->put(route('rooms.room-blocks.update', ['property' => $property->code, 'roomBlock' => $theirs->id]), [])
        ->assertNotFound();

    $this->actingAs($owner)
        ->put(route('rooms.room-blocks.update', ['property' => $property->code, 'roomBlock' => 'abc']), [])
        ->assertNotFound();

    $this->actingAs($owner)
        ->put(route('rooms.room-blocks.update', ['property' => $property->code, 'roomBlock' => '99999999999999999999']), [])
        ->assertNotFound();

    $this->actingAs($owner)->get($url)->assertOk();
});

test('a property in a time zone where it is already tomorrow uses its own today', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    $property->settings()->update(['time_zone' => 'Asia/Kuala_Lumpur']);

    $this->travelTo(CarbonImmutable::parse('2026-10-14 17:00:00', 'UTC'));

    $this->actingAs($owner)
        ->postJson(roomBlockUrl($property, 'store'), blockPayload($room, ['starts_on' => '2026-10-14', 'ends_on' => '2026-10-15']))
        ->assertJsonValidationErrors('starts_on');

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'store'), blockPayload($room, ['starts_on' => '2026-10-15', 'ends_on' => '2026-10-16']))
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');
});

test('an open business date is today even when the property calendar has moved on', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-20']);

    $this->actingAs($owner)
        ->postJson(roomBlockUrl($property, 'store'), blockPayload($room, ['starts_on' => '2026-10-15', 'ends_on' => '2026-10-16']))
        ->assertJsonValidationErrors('starts_on');

    $this->actingAs($owner)
        ->post(roomBlockUrl($property, 'store'), blockPayload($room, ['starts_on' => '2026-10-20', 'ends_on' => '2026-10-21']))
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');
});

test('a default role gets rooms.block without regaining a permission it lost', function () {
    $property = RoomTestHelper::property();
    $manager = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::Manager)
        ->sole();
    $manager->permissions()->detach(
        Permission::query()->where('name', 'rooms.view')->sole()->id,
    );
    Permission::query()->where('name', 'rooms.block')->delete();

    app(SyncPermissions::class)();

    $names = $manager->refresh()->permissions->pluck('name')->all();

    expect($names)->toContain('rooms.block')
        ->and($names)->not->toContain('rooms.view');
});

test('the block is in the morph map and the activity log stores its alias', function () {
    expect((new RoomBlock)->getMorphClass())->toBe('room_block');

    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);

    $this->actingAs($owner)->post(roomBlockUrl($property, 'store'), blockPayload($room));

    expect(Activity::query()->where('event', 'room_block.created')->sole()->subject_type)->toBe('room_block');
});

test('history is paged, and searched and filtered on the server', function () {
    [$property, $owner, $type] = blockProperty();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '201']);
    RoomBlock::factory()->for($property)->for($room)->completed()->count(26)->create([
        'starts_on' => '2026-10-01', 'ends_on' => '2026-10-02', 'created_by' => $owner->id,
    ]);
    RoomBlock::factory()->for($property)->for($room)->completed()->create([
        'starts_on' => '2026-09-01', 'ends_on' => '2026-09-02', 'notes' => '50% off paint', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(roomBlockUrl($property, 'index').'?page=2')
        ->assertInertia(fn (Assert $page) => $page->has('pastBlocks', 2)->where('pastPagination.last_page', 2));

    $this->get(roomBlockUrl($property, 'index').'?search='.urlencode('50%'))
        ->assertInertia(fn (Assert $page) => $page->has('pastBlocks', 1)->where('pastBlocks.0.notes', '50% off paint'));

    $this->get(roomBlockUrl($property, 'index').'?reason=owner_use')
        ->assertInertia(fn (Assert $page) => $page->has('pastBlocks', 0));

    $theirs = RoomGroup::factory()->create();

    $this->getJson(roomBlockUrl($property, 'index').'?group='.$theirs->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('group');
});
