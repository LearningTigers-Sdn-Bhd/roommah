<?php

declare(strict_types=1);

use App\Actions\BusinessDates\OpenBusinessDate;
use App\Actions\Housekeeping\FinishRoomCleaning;
use App\Actions\Housekeeping\StartRoomCleaning;
use App\Actions\Housekeeping\UpdateBedStatus;
use App\Actions\Housekeeping\UpdateHousekeepingRoomStatus;
use App\Enums\Housekeeping\HousekeepingBulkAction;
use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Housekeeping\HousekeepingStay;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\FrontDesk\StayView\StayViewQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function assertNoSensitiveKeysRecursively(array $payload, array $forbiddenKeyFragments, array $forbiddenValues): void
{
    foreach ($payload as $key => $value) {
        if (is_string($key)) {
            $lowerKey = strtolower($key);

            foreach ($forbiddenKeyFragments as $fragment) {
                expect($lowerKey)->not->toContain($fragment, "Sensitive key [{$key}] leaked to housekeeping user");
            }
        }

        if (is_array($value)) {
            assertNoSensitiveKeysRecursively($value, $forbiddenKeyFragments, $forbiddenValues);
        } elseif (is_string($value)) {
            foreach ($forbiddenValues as $secret) {
                expect($value)->not->toContain($secret, "Sensitive value [{$secret}] leaked to housekeeping user");
            }
        }
    }
}

test('room status transitions, inspection permission, idempotency, and room blocks are enforced', function () {
    $this->travelTo('2026-10-15 10:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15'));

    $roomType = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->for($roomType)->create(['number' => '101']);
    $room->status()->update(['status' => HousekeepingStatus::Dirty->value]);

    // Illegal transition Dirty -> Inspected refused even for Owner
    expect(app(UpdateHousekeepingRoomStatus::class)($owner, $room, HousekeepingStatus::Inspected))
        ->toBe(HousekeepingRefusal::InvalidTransition);

    // Dirty -> Clean succeeds for Housekeeper
    expect(app(UpdateHousekeepingRoomStatus::class)($housekeeper, $room, HousekeepingStatus::Clean))->toBeNull();
    expect($room->status->refresh()->status)->toBe(HousekeepingStatus::Clean);

    // Repeated Clean -> Clean writes no duplicate activity
    $beforeCount = Activity::query()->where('event', 'housekeeping.room_status.changed')->count();
    expect(app(UpdateHousekeepingRoomStatus::class)($housekeeper, $room, HousekeepingStatus::Clean))->toBeNull();
    expect(Activity::query()->where('event', 'housekeeping.room_status.changed')->count())->toBe($beforeCount);

    // Clean -> Inspected refused for Housekeeper without housekeeping.inspect
    expect(app(UpdateHousekeepingRoomStatus::class)($housekeeper, $room, HousekeepingStatus::Inspected))
        ->toBe(HousekeepingRefusal::InspectionRequired);

    // Clean -> Inspected succeeds for Owner
    expect(app(UpdateHousekeepingRoomStatus::class)($owner, $room, HousekeepingStatus::Inspected))->toBeNull();
    expect($room->status->refresh()->status)->toBe(HousekeepingStatus::Inspected);

    // Inspected -> Dirty succeeds
    expect(app(UpdateHousekeepingRoomStatus::class)($housekeeper, $room, HousekeepingStatus::Dirty))->toBeNull();

    // Blocked room refuses status change
    RoomBlock::factory()->for($property)->for($room)->create([
        'reason' => RoomBlockReason::Maintenance,
        'starts_on' => '2026-10-15',
        'ends_on' => '2026-10-16',
        'created_by' => $owner->id,
    ]);

    expect(app(UpdateHousekeepingRoomStatus::class)($owner, $room, HousekeepingStatus::Clean))
        ->toBe(HousekeepingRefusal::OutOfService);
});

test('cleaning lifecycle enforces single open cleaning, does not downgrade Inspected, validates overlaps, and blocks unauthorized time edits', function () {
    $this->travelTo('2026-10-15 10:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $foreignStaff = PropertyTestHelper::addStaff($otherProperty, DefaultRoleEnum::Housekeeping);
    $inactiveStaff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping, User::factory()->create(['deactivated_at' => now()]));
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15'));

    $roomType = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->for($roomType)->create(['number' => '202']);
    $room->status()->update(['status' => HousekeepingStatus::Dirty->value]);

    $startUrl = route('housekeeping.rooms.cleanings.start', [$property, $room]);
    $this->actingAs($owner)->postJson($startUrl)->assertUnprocessable()->assertJsonValidationErrors('housekeeper_id');
    $room->status()->update(['assigned_to' => $housekeeper->id]);
    $this->postJson($startUrl)->assertSuccessful();
    expect(RoomCleaning::query()->where('room_id', $room->id)->sole()->housekeeper_id)->toBe($housekeeper->id);
    expect(app(FinishRoomCleaning::class)($owner, $room))->toBeNull();
    $room->status()->update(['status' => HousekeepingStatus::Dirty->value]);

    // Foreign and inactive staff refused
    expect(app(StartRoomCleaning::class)($owner, $room, $foreignStaff))->toBe(HousekeepingRefusal::ForeignHousekeeper);
    expect(app(StartRoomCleaning::class)($owner, $room, $inactiveStaff))->toBe(HousekeepingRefusal::InactiveHousekeeper);

    // Start cleaning succeeds and assigns housekeeper
    expect(app(StartRoomCleaning::class)($housekeeper, $room, $housekeeper))->toBeNull();
    expect($room->status->refresh()->assigned_to)->toBe($housekeeper->id);

    // Duplicate open cleaning refused in code AND by PostgreSQL partial unique index
    expect(app(StartRoomCleaning::class)($housekeeper, $room, $housekeeper))->toBe(HousekeepingRefusal::CleaningInProgress);
    expect(fn () => DB::transaction(fn () => RoomCleaning::factory()->for($property)->for($room)->create([
        'housekeeper_id' => $housekeeper->id,
        'created_by' => $owner->id,
        'finished_at' => null,
    ])))->toThrow(QueryException::class);

    $corrected = Room::factory()->for($property)->for($roomType)->create(['number' => '203']);
    $corrected->status()->update(['status' => HousekeepingStatus::Dirty->value]);
    $this->actingAs($owner)->postJson(route('housekeeping.rooms.cleanings.store', [$property, $corrected]), [
        'housekeeper_id' => $housekeeper->id,
        'started_at' => '2026-10-15 08:00:00',
        'finished_at' => '2026-10-15 08:30:00',
    ])->assertSuccessful();
    expect($corrected->status()->firstOrFail()->status)->toBe(HousekeepingStatus::Clean);

    $saved = RoomCleaning::query()->where('room_id', $corrected->id)->sole();
    expect($saved->started_at->setTimezone($property->settings->time_zone)->format('H:i'))->toBe('08:00');

    // Finish after 25 mins advances Dirty -> Clean
    $this->travel(25)->minutes();
    expect(app(FinishRoomCleaning::class)($housekeeper, $room))->toBeNull();
    expect($room->status->refresh()->status)->toBe(HousekeepingStatus::Clean);

    // Duplicate finish refused
    expect(app(FinishRoomCleaning::class)($housekeeper, $room))->toBe(HousekeepingRefusal::NoOpenCleaning);

    // Finishing when already Inspected must NOT downgrade Inspected to Clean
    expect(app(UpdateHousekeepingRoomStatus::class)($owner, $room, HousekeepingStatus::Inspected))->toBeNull();
    $this->travel(10)->minutes();
    expect(app(StartRoomCleaning::class)($owner, $room, $housekeeper))->toBeNull();
    $this->travel(10)->minutes();
    expect(app(FinishRoomCleaning::class)($owner, $room))->toBeNull();
    expect($room->status->refresh()->status)->toBe(HousekeepingStatus::Inspected);

    // Housekeeper without housekeeping.edit-times gets 403 on manual cleaning times
    $this->actingAs($housekeeper)
        ->postJson(route('housekeeping.rooms.cleanings.store', [$property, $room]), [
            'housekeeper_id' => $housekeeper->id,
            'started_at' => '2026-10-15 08:00:00',
            'finished_at' => '2026-10-15 08:30:00',
        ])
        ->assertForbidden();

    // Owner with housekeeping.edit-times: invalid range & overlapping range refused
    $this->actingAs($owner)
        ->postJson(route('housekeeping.rooms.cleanings.store', [$property, $room]), [
            'housekeeper_id' => $housekeeper->id,
            'started_at' => '2026-10-15 09:30:00',
            'finished_at' => '2026-10-15 09:00:00',
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', HousekeepingRefusal::InvalidCleaningTimes->value);

    $this->actingAs($owner)
        ->postJson(route('housekeeping.rooms.cleanings.store', [$property, $room]), [
            'housekeeper_id' => $housekeeper->id,
            'started_at' => '2026-10-15 10:10:00+00:00',
            'finished_at' => '2026-10-15 10:20:00+00:00',
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', HousekeepingRefusal::OverlappingCleaning->value);
});

test('dorm bed statuses sync room summary, exclude archived beds, and respect bed and room blocks', function () {
    $this->travelTo('2026-10-15 10:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15'));

    $dormType = RoomType::factory()->for($property)->create(['sell_unit' => SellUnit::Bed]);
    $room = Room::factory()->for($property)->for($dormType)->create(['number' => 'D1']);
    $room->status()->update(['status' => HousekeepingStatus::Clean->value]);

    $bed1 = Bed::factory()->for($room)->create(['label' => 'B1']);
    $bed2 = Bed::factory()->for($room)->create(['label' => 'B2']);
    $archivedBed = Bed::factory()->for($room)->create(['label' => 'B3', 'archived_at' => now()]);
    $bed1->status()->update(['status' => HousekeepingStatus::Clean->value]);
    $bed2->status()->update(['status' => HousekeepingStatus::Clean->value]);
    $archivedBed->status()->update(['status' => HousekeepingStatus::Dirty->value]);

    // Marking bed1 Dirty makes dorm Dirty
    expect(app(UpdateBedStatus::class)($owner, $bed1, HousekeepingStatus::Dirty))->toBeNull();
    expect($room->status->refresh()->status)->toBe(HousekeepingStatus::Dirty);

    // Cleaning bed1 makes dorm Clean (archived dirty bed3 is ignored!)
    expect(app(UpdateBedStatus::class)($owner, $bed1, HousekeepingStatus::Clean))->toBeNull();
    expect($room->status->refresh()->status)->toBe(HousekeepingStatus::Clean);

    // Inspecting only bed1 leaves dorm Clean; inspecting bed2 too makes dorm Inspected
    expect(app(UpdateBedStatus::class)($owner, $bed1, HousekeepingStatus::Inspected))->toBeNull();
    expect($room->status->refresh()->status)->toBe(HousekeepingStatus::Clean);

    expect(app(UpdateBedStatus::class)($owner, $bed2, HousekeepingStatus::Inspected))->toBeNull();
    expect($room->status->refresh()->status)->toBe(HousekeepingStatus::Inspected);

    // Bed block refuses bed update
    RoomBlock::factory()->for($property)->for($room)->create([
        'bed_id' => $bed1->id,
        'reason' => RoomBlockReason::Maintenance,
        'starts_on' => '2026-10-15',
        'ends_on' => '2026-10-15',
        'created_by' => $owner->id,
    ]);
    expect(app(UpdateBedStatus::class)($owner, $bed1, HousekeepingStatus::Dirty))
        ->toBe(HousekeepingRefusal::OutOfService);
});

test('housekeeping board enforces privacy, DND business-date rollover, Stay View DND, partial bulk failures, and fixed query counts', function () {
    $this->travelTo('2026-10-15 10:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15'));

    $roomType = RoomType::factory()->for($property)->create();
    $room1 = Room::factory()->for($property)->for($roomType)->create(['number' => '301']);
    $room2 = Room::factory()->for($property)->for($roomType)->create(['number' => '302']);
    $room1->status()->update(['status' => HousekeepingStatus::Dirty->value]);
    $room2->status()->update(['status' => HousekeepingStatus::Dirty->value]);

    RoomBlock::factory()->for($property)->for($room2)->create([
        'reason' => RoomBlockReason::Maintenance,
        'starts_on' => '2026-10-15',
        'ends_on' => '2026-10-15',
        'created_by' => $owner->id,
    ]);

    $guest = Guest::factory()->for($property)->create([
        'full_name' => 'Secret Contact Guest',
        'phone' => '+60198887777',
        'email' => 'private-guest@example.test',
        'address_line1' => '99 Secret Lane',
    ]);
    $reservation = Reservation::factory()->for($property)->create(['booker_guest_id' => $guest->id]);
    $unit = ReservationUnit::factory()->for($property)->for($reservation)->for($roomType)->create([
        'arrival_date' => '2026-10-15',
        'departure_date' => '2026-10-16',
    ]);
    UnitNight::factory()->for($unit)->create([
        'date' => '2026-10-15',
        'room_id' => $room1->id,
        'base_amount' => '350.00',
        'amount' => '350.00',
    ]);
    UnitGuest::factory()->for($unit)->for($guest)->create(['is_primary' => true]);

    // Finance user without housekeeping.view gets 403
    $this->actingAs($finance)->get(route('housekeeping.index', $property))->assertForbidden();
    $this->actingAs($finance)->get(route('housekeeping.print', $property))->assertForbidden();

    // Set DND on room1 -> reflected on BOTH housekeeping board AND Stay View!
    $this->actingAs($housekeeper)
        ->putJson(route('housekeeping.rooms.dnd', [$property, $room1]), ['value' => true])
        ->assertOk();

    $stayRowsToday = app(StayViewQuery::class)->rows($property);
    $stayRoom1 = collect($stayRowsToday)->firstWhere('room_id', $room1->id);
    expect($stayRoom1['do_not_disturb'])->toBeTrue();

    // Bulk mark_clean across room1 (dirty) and room2 (blocked) -> partial failure
    $this->actingAs($housekeeper)
        ->postJson(route('housekeeping.rooms.bulk', $property), [
            'action' => HousekeepingBulkAction::MarkClean->value,
            'room_ids' => [$room1->id, $room2->id],
        ])
        ->assertOk()
        ->assertJsonPath('updated', 1)
        ->assertJsonPath('failed.'.$room2->id, HousekeepingRefusal::OutOfService->value);

    // Recursive privacy assertion on Housekeeping board for Housekeeping role
    $response = $this->actingAs($housekeeper)
        ->get(route('housekeeping.index', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('housekeeping/index')
            ->where('board.date', '2026-10-15')
            ->where('board.rooms.0.do_not_disturb', true)
            ->where('board.rooms.0.stay', HousekeepingStay::Arriving->value));

    $boardProps = $response->inertiaProps('board');
    assertNoSensitiveKeysRecursively(
        $boardProps,
        ['phone', 'email', 'address', 'identity', 'passport', 'rate', 'price', 'amount', 'total_charges', 'balance', 'deposit', 'payment', 'folio', 'snapshot', 'signature'],
        ['Secret Contact Guest', '+60198887777', 'private-guest@example.test', '99 Secret Lane', '350.00'],
    );

    // Print sheet PDF succeeds for housekeeper
    $this->actingAs($housekeeper)
        ->get(route('housekeeping.print', $property))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // Fixed query count with 2 rooms vs 12 rooms
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($housekeeper)->get(route('housekeeping.index', $property))->assertOk();
    $queriesSmall = count(DB::getQueryLog());

    for ($i = 1; $i <= 10; $i++) {
        Room::factory()->for($property)->for($roomType)->create(['number' => '40'.$i]);
    }

    DB::flushQueryLog();
    $this->actingAs($housekeeper)->get(route('housekeeping.index', $property))->assertOk();
    $queriesLarge = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesLarge)->toBe($queriesSmall);

    // DND automatically rolls over when business date advances
    DB::table('business_dates')->where('property_id', $property->id)->update(['status' => 'closed']);
    DB::table('business_dates')->insert([
        'property_id' => $property->id,
        'date' => '2026-10-16',
        'status' => 'open',
        'opened_at' => now(),
    ]);
    $stayRowsTomorrow = app(StayViewQuery::class)->rows($property);
    expect(collect($stayRowsTomorrow)->firstWhere('room_id', $room1->id)['do_not_disturb'])->toBeFalse();
});
