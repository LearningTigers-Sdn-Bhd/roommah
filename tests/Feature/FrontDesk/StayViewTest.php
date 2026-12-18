<?php

declare(strict_types=1);

use App\Actions\FrontDesk\MoveUnit;
use App\Enums\FrontDesk\OccupancyPosition;
use App\Enums\FrontDesk\TimelineOccupancyRows;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\FrontDesk\TimelineSetting;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\FrontDesk\StayView\StayViewOccupancy;
use App\Services\FrontDesk\StayView\StayViewOverlays;
use App\Services\FrontDesk\StayView\StayViewQuery;
use App\Services\FrontDesk\StayView\StayViewVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo('2026-06-10 10:00:00');
});

/**
 * @param  list<string>  $permissions
 */
function makeStayViewStaff(Property $property, array $permissions): User
{
    $role = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'SV '.Str::random(6),
        'guard_name' => 'web',
    ]);
    $role->syncPermissions($permissions);

    return PropertyTestHelper::addStaff($property, $role);
}

test('stay view distinguishes private rooms and dorm beds without double counting, splits moved stays, shows unassigned lane, day-use, and blocks', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    setPermissionsTeamId($property->id);

    // Add a 2-bed shared dorm room (must produce 2 bed rows, NOT 1 room + 2 beds).
    $dormType = RoomType::factory()->for($property)->create(['name' => 'Dorm', 'sell_unit' => SellUnit::Bed]);
    $dormRoom = Room::factory()->for($property)->for($dormType)->create(['number' => 'D1', 'position' => 10]);
    $bedA = Bed::factory()->for($dormRoom)->create(['label' => 'Bed A', 'position' => 1]);
    $bedB = Bed::factory()->for($dormRoom)->create(['label' => 'Bed B', 'position' => 2]);

    // 1. Private room stay moved on night 2 (splits into 2 segments: room101 on Jun 10, room102 on Jun 11).
    $moved = FrontDeskTestHelper::createOvernightUnit(
        $property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'],
    );
    app(MoveUnit::class)($owner, $moved['unit'], $ctx['room102'], CarbonImmutable::parse('2026-06-11'), 'Guest upgrade');

    // 2. Unassigned private room stay on Jun 10.
    FrontDeskTestHelper::createOvernightUnit(
        $property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', null,
    );

    // 3. Dorm bed stay on Bed A for Jun 10.
    FrontDeskTestHelper::createOvernightUnit(
        $property, $dormType, $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', null, $bedA,
    );

    // 4. Room block on Bed B for Jun 10.
    RoomBlock::factory()->for($property)->create([
        'room_id' => $dormRoom->id,
        'bed_id' => $bedB->id,
        'starts_on' => '2026-06-10',
        'ends_on' => '2026-06-10',
        'reason' => RoomBlockReason::Maintenance,
        'notes' => 'Broken ladder',
    ]);

    // 5. Day-use marker on room102 for Jun 10.
    $duRes = Reservation::factory()->for($property)->create(['booking_source_id' => $ctx['source']->id]);
    $duUnit = ReservationUnit::factory()->for($property)->for($duRes)->create([
        'room_type_id' => $ctx['roomType']->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'stay_type' => StayType::DayUse,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-10',
        'status' => UnitStatus::Confirmed,
    ]);
    UnitDayUse::factory()->create([
        'reservation_unit_id' => $duUnit->id,
        'room_id' => $ctx['room102']->id,
        'date' => '2026-06-10',
        'starts_at' => '11:00:00',
        'ends_at' => '15:00:00',
    ]);

    $query = app(StayViewQuery::class);
    $overlays = app(StayViewOverlays::class);
    $occupancy = app(StayViewOccupancy::class);
    $from = CarbonImmutable::parse('2026-06-10');
    $to = CarbonImmutable::parse('2026-06-12');

    $rows = $query->rows($property);
    // 2 private rooms (101, 102) + 2 dorm beds (Bed A, Bed B) = 4 rows (NO double counting!).
    expect($rows)->toHaveCount(4);

    $stays = $query->stays($property, $from, $to, canViewGuests: true, canViewFolio: true);
    expect($stays)->toHaveCount(3);

    $movedStay = collect($stays)->firstWhere('unit_id', $moved['unit']->id);
    expect($movedStay['segments'])->toHaveCount(2);
    expect($movedStay['segments'][0]['row_key'])->toBe('room-'.$ctx['room101']->id);
    expect($movedStay['segments'][1]['row_key'])->toBe('room-'.$ctx['room102']->id);

    $unassignedStay = collect($stays)->first(static fn (array $s): bool => str_starts_with($s['segments'][0]['row_key'], 'unassigned-'));
    expect($unassignedStay)->not->toBeNull();
    expect($unassignedStay['segments'][0]['row_key'])->toBe('unassigned-'.$ctx['roomType']->id);

    $blocks = $overlays->blocks($property, $from, $to, withNotes: true);
    expect($blocks)->toHaveCount(1);
    expect($blocks[0]['notes'])->toBe('Broken ladder');

    $dayUses = $overlays->dayUses($property, $from, $to, canViewGuests: true);
    expect($dayUses)->toHaveCount(1);
    expect($dayUses[0]['room_id'])->toBe($ctx['room102']->id);

    // Occupancy on 2026-06-10:
    // Private rooms: inventory=2, blocked=0, sold=2 (1 assigned + 1 unassigned), free=0, 100.0%
    // Shared dorms: inventory=2, blocked=1 (Bed B), available=1, sold=1 (Bed A), free=0, 100.0%
    // Total: inventory=4, blocked=1, available=3, sold=3, free=0, 100.0%
    $occ = $occupancy->calculate(['2026-06-10'], $rows, $stays, $blocks);
    expect($occ['private_rooms'][0])->toMatchArray(['inventory' => 2, 'blocked' => 0, 'available' => 2, 'sold' => 2, 'free' => 0, 'occupancy_percent' => 100.0]);
    expect($occ['shared_dorms'][0])->toMatchArray(['inventory' => 2, 'blocked' => 1, 'available' => 1, 'sold' => 1, 'free' => 0, 'occupancy_percent' => 100.0]);
    expect($occ['total'][0])->toMatchArray(['inventory' => 4, 'blocked' => 1, 'available' => 3, 'sold' => 3, 'free' => 0, 'occupancy_percent' => 100.0]);
});

test('stay view enforces guest, folio, and block-note permission filtering and property isolation', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $otherCtx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $stay = FrontDeskTestHelper::createOvernightUnit(
        $ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'],
    );
    RoomBlock::factory()->for($ctx['property'])->create([
        'room_id' => $ctx['room102']->id,
        'starts_on' => '2026-06-10',
        'ends_on' => '2026-06-11',
        'reason' => RoomBlockReason::Maintenance,
        'notes' => 'Private note',
    ]);

    // Staff with ONLY front-desk.view (no guests.view, no reservations.view, no rooms.block).
    $viewer = makeStayViewStaff($ctx['property'], [PermissionEnum::FrontDeskView->value]);

    $this->actingAs($viewer)
        ->get(route('front-desk.timeline', ['property' => $ctx['property'], 'from' => '2026-06-10', 'to' => '2026-06-12']))
        ->assertOk();

    // Verify permission-filtered read models directly.
    $stays = app(StayViewQuery::class)->stays($ctx['property'], CarbonImmutable::parse('2026-06-10'), CarbonImmutable::parse('2026-06-12'), false, false);
    expect($stays[0]['guest_name'])->toBeNull();
    expect($stays[0]['nationality_code'])->toBeNull();

    $visible = fn () => app(StayViewQuery::class)->stays($ctx['property'], CarbonImmutable::parse('2026-06-10'), CarbonImmutable::parse('2026-06-12'), true, false);
    $details = $visible()[0];
    expect($details['nationality_code'])->toBe('MY')
        ->and($details['arrival_time'])->toBe($stay['unit']->arrival_time)
        ->and($details['departure_time'])->toBe($stay['unit']->departure_time);
    $stay['guest']->update(['nationality_code' => null]);
    expect($visible()[0]['nationality_code'])->toBeNull();
    expect($stays[0]['balance_due'])->toBeNull();

    $blocks = app(StayViewOverlays::class)->blocks($ctx['property'], CarbonImmutable::parse('2026-06-10'), CarbonImmutable::parse('2026-06-12'), false);
    expect($blocks[0]['notes'])->toBeNull();

    // Folio peek requires folio.view (403 without it).
    $this->actingAs($viewer)
        ->getJson(route('front-desk.stays.folio', ['property' => $ctx['property'], 'reservation' => $stay['reservation']]))
        ->assertForbidden();

    // Owner gets folio peek JSON; foreign property returns 404.
    $owner = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    $this->actingAs($owner)
        ->getJson(route('front-desk.stays.folio', ['property' => $ctx['property'], 'reservation' => $stay['reservation']]))
        ->assertOk()
        ->assertJsonStructure(['room_total', 'charged', 'scheduled_total', 'projected_total', 'paid', 'balance', 'projected_balance']);

    $this->actingAs($owner)
        ->get(route('front-desk.timeline', ['property' => $otherCtx['property']]))
        ->assertNotFound();

    // Room view & version endpoint work and malformed date inputs return 422 (never 500).
    $this->actingAs($owner)
        ->get(route('front-desk.rooms', ['property' => $ctx['property'], 'date' => '2026-06-10']))
        ->assertOk();

    $this->actingAs($owner)
        ->getJson(route('front-desk.timeline', ['property' => $ctx['property'], 'from' => 'not-a-date']))
        ->assertUnprocessable();

    $v1 = $this->actingAs($owner)
        ->getJson(route('front-desk.timeline.version', ['property' => $ctx['property'], 'from' => '2026-06-10', 'to' => '2026-06-23']))
        ->assertOk()
        ->json('version');

    expect($v1)->toBeString()->not->toBeEmpty();

    // Mutating a room block changes the lightweight version token.
    RoomBlock::factory()->for($ctx['property'])->create([
        'room_id' => $ctx['room101']->id,
        'starts_on' => '2026-06-15',
        'ends_on' => '2026-06-16',
        'reason' => RoomBlockReason::Maintenance,
    ]);
    $v2 = app(StayViewVersion::class)->forWindow($ctx['property'], CarbonImmutable::parse('2026-06-10'), CarbonImmutable::parse('2026-06-23'))['version'];
    expect($v2)->not->toBe($v1);
});

test('timeline settings validate property rate plan ownership and permissions', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $otherCtx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $owner = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    $noSettings = makeStayViewStaff($ctx['property'], [PermissionEnum::FrontDeskView->value]);

    // Missing settings.manage -> 403.
    $this->actingAs($noSettings)
        ->put(route('settings.timeline.update', ['property' => $ctx['property']]), [
            'occupancy_position' => OccupancyPosition::Top->value,
            'occupancy_rows' => TimelineOccupancyRows::Both->value,
            'default_rate_plan_id' => $ctx['ratePlan']->id,
        ])
        ->assertForbidden();

    // Foreign property rate plan -> 422.
    $this->actingAs($owner)
        ->putJson(route('settings.timeline.update', ['property' => $ctx['property']]), [
            'occupancy_position' => OccupancyPosition::Top->value,
            'occupancy_rows' => TimelineOccupancyRows::Both->value,
            'default_rate_plan_id' => $otherCtx['ratePlan']->id,
        ])
        ->assertUnprocessable();

    // Valid property rate plan saves cleanly.
    $this->actingAs($owner)
        ->put(route('settings.timeline.update', ['property' => $ctx['property']]), [
            'occupancy_position' => OccupancyPosition::Top->value,
            'occupancy_rows' => TimelineOccupancyRows::Both->value,
            'default_rate_plan_id' => $ctx['ratePlan']->id,
        ])
        ->assertRedirect();

    $saved = TimelineSetting::forProperty($ctx['property']);
    expect($saved->occupancy_position)->toBe(OccupancyPosition::Top);
    expect($saved->occupancy_rows)->toBe(TimelineOccupancyRows::Both);
    expect($saved->default_rate_plan_id)->toBe($ctx['ratePlan']->id);
});

test('timeline read model runs a fixed number of queries regardless of room and stay volume', function (): void {
    $small = FrontDeskTestHelper::setupProperty('2026-06-10');
    FrontDeskTestHelper::createOvernightUnit(
        $small['property'], $small['roomType'], $small['ratePlan'], $small['source'], '2026-06-10', '2026-06-13', $small['room101'],
    );

    $large = FrontDeskTestHelper::setupProperty('2026-06-10');
    for ($i = 1; $i <= 18; $i++) {
        $room = Room::factory()->for($large['property'])->for($large['roomType'])->create(['number' => '3'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        FrontDeskTestHelper::createOvernightUnit(
            $large['property'], $large['roomType'], $large['ratePlan'], $large['source'], '2026-06-10', '2026-06-14', $room,
        );
    }

    $query = app(StayViewQuery::class);
    $overlays = app(StayViewOverlays::class);
    $from = CarbonImmutable::parse('2026-06-10');
    $to = CarbonImmutable::parse('2026-06-23');

    $measure = static function (Property $p) use ($query, $overlays, $from, $to): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $query->window($p, $from, $to);
        $query->rows($p);
        $query->stays($p, $from, $to, true, true);
        $overlays->dayUses($p, $from, $to, true);
        $overlays->blocks($p, $from, $to, true);
        $overlays->rates($p, $from, $to);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $smallQueries = $measure($small['property']);
    $largeQueries = $measure($large['property']);

    expect($largeQueries)->toBe($smallQueries);
});
