<?php

declare(strict_types=1);

use App\Actions\FrontDesk\AutoAssignBookedUnit;
use App\Actions\FrontDesk\AutoAssignRooms;
use App\Actions\FrontDesk\CheckInAllUnits;
use App\Actions\FrontDesk\CheckInAndCollect;
use App\Actions\FrontDesk\CheckInEndedStay;
use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\FrontDesk\CheckInWalkIn;
use App\Actions\FrontDesk\UndoCheckIn;
use App\Actions\FrontDesk\UnitStayResult;
use App\Actions\Reservations\AssignBed;
use App\Actions\Reservations\AssignmentResult;
use App\Actions\Reservations\AssignRoom;
use App\Data\FrontDesk\CollectNowData;
use App\Data\FrontDesk\WalkInCollectData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Data\Reservations\UnitPickData;
use App\Enums\FrontDesk\EndedStayChoice;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Events\FrontDesk\StayCheckedIn;
use App\Events\FrontDesk\StayCheckInUndone;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Tax;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitDayUse;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Services\FrontDesk\StayDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('room and bed assignment enforces compatibility, prevents conflicts, and orders auto-assignment deterministically', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-10 09:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10', autoAssign: true);
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::FrontDesk);

    $stayA = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');
    $stayB = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');

    // Mark room 101 dirty so auto-assign picks clean room 102 first.
    RoomStatus::query()->where('room_id', $ctx['room101']->id)->update(['status' => HousekeepingStatus::Dirty]);
    RoomStatus::query()->where('room_id', $ctx['room102']->id)->update(['status' => HousekeepingStatus::Clean]);

    $auto = app(AutoAssignBookedUnit::class)($staff, $stayA['unit']);
    expect($auto?->isRefused())->toBeFalse()
        ->and($stayA['unit']->nights()->pluck('room_id')->unique()->all())->toBe([$ctx['room102']->id]);

    // Assigning room 102 to stay B fails with room_not_free.
    $conflict = app(AssignRoom::class)($staff, $stayB['unit'], $ctx['room102']);
    expect($conflict->isRefused())->toBeTrue()
        ->and($conflict->refusal)->toBe(AssignmentResult::REFUSAL_ROOM_NOT_FREE);

    // Auto-assign falls back to dirty room 101 when clean 102 is taken.
    $fallback = app(AutoAssignRooms::class)($staff, $stayB['unit']);
    expect($fallback->isRefused())->toBeFalse()
        ->and($stayB['unit']->nights()->pluck('room_id')->unique()->all())->toBe([$ctx['room101']->id]);

    // Third stay has no free rooms left -> no_free_unit.
    $stayC = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');
    $noneFree = app(AutoAssignRooms::class)($staff, $stayC['unit']);
    expect($noneFree->isRefused())->toBeTrue()
        ->and($noneFree->refusal)->toBe(AssignmentResult::REFUSAL_NO_FREE_UNIT);

    // Dorm bed assignment and ordering.
    $dormType = RoomType::factory()->for($ctx['property'])->create(['name' => 'Dorm', 'sell_unit' => SellUnit::Bed, 'max_adults' => 1]);
    $dormRoom = Room::factory()->for($ctx['property'])->for($dormType)->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => 'D1', 'position' => 1]);
    RoomStatus::query()->updateOrCreate(['room_id' => $dormRoom->id], ['status' => HousekeepingStatus::Clean]);
    $bed1 = Bed::factory()->for($dormRoom)->create(['label' => 'B1', 'position' => 1]);
    $bed2 = Bed::factory()->for($dormRoom)->create(['label' => 'B2', 'position' => 2]);

    $dormStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $dormType, $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11');
    $bedAssigned = app(AssignBed::class)($staff, $dormStay['unit'], $bed1);
    expect($bedAssigned->isRefused())->toBeFalse()
        ->and($dormStay['unit']->nights()->pluck('bed_id')->unique()->all())->toBe([$bed1->id]);

    $dormStay2 = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $dormType, $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11');
    $bedAuto = app(AutoAssignRooms::class)($staff, $dormStay2['unit']);
    expect($bedAuto->isRefused())->toBeFalse()
        ->and($dormStay2['unit']->nights()->pluck('bed_id')->unique()->all())->toBe([$bed2->id]);
});

test('a refused check-in rolls back automatic room assignment', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-10 09:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10', autoAssign: true);
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::FrontDesk);
    Tax::query()->where('property_id', $ctx['property']->id)->where('foreign_guests_only', true)->update(['enabled' => true, 'collect_at_check_in' => true]);
    $unassigned = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', null, nationality: null);
    expect(app(CheckInUnit::class)($staff, $unassigned['unit'])->refusal)->toBe(UnitStayResult::REFUSAL_NATIONALITY_REQUIRED);
    expect($unassigned['unit']->nights()->whereNotNull('room_id')->exists())->toBeFalse();
});

test('check-in handles normal arrival, duplicates, missing assignment, early arrival, late catch-up, and pending vs overdue audit', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-10 09:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10', autoAssign: false);
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::FrontDesk);

    Event::fake([StayCheckedIn::class]);

    // 1. Check-in without assignment refused when auto_assign_rooms is off.
    $unassigned = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');
    $noRoom = app(CheckInUnit::class)($staff, $unassigned['unit']);
    expect($noRoom->refusal)->toBe(UnitStayResult::REFUSAL_NO_ROOM_ASSIGNED);

    // 2. Assign and check in successfully.
    app(AssignRoom::class)($staff, $unassigned['unit'], $ctx['room101']);
    $ok = app(CheckInUnit::class)($staff, $unassigned['unit']);
    expect($ok->isRefused())->toBeFalse()
        ->and($ok->unit?->status)->toBe(UnitStatus::CheckedIn)
        ->and($unassigned['reservation']->refresh()->status)->toBe(ReservationStatus::InHouse);
    Event::assertDispatched(StayCheckedIn::class, 1);

    // 3. Duplicate check-in refused.
    $dup = app(CheckInUnit::class)($staff, $unassigned['unit']->refresh());
    expect($dup->refusal)->toBe(UnitStayResult::REFUSAL_INVALID_STATUS);

    // 4. Early arrival refused.
    $future = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-12', '2026-06-13', $ctx['room102']);
    $early = app(CheckInUnit::class)($staff, $future['unit']);
    expect($early->refusal)->toBe(UnitStayResult::REFUSAL_ARRIVAL_NOT_REACHED);

    // 5. Pending audit (calendar = businessDate + 1) vs Overdue audit (calendar >= businessDate + 2).
    $stayDay = app(StayDay::class);
    $bd = CarbonImmutable::parse('2026-06-10');
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 01:00:00', 'Asia/Kuala_Lumpur'));
    expect($stayDay->isAuditPending($ctx['property'], $bd))->toBeTrue()
        ->and($stayDay->isAuditOverdue($ctx['property'], $bd))->toBeFalse();

    $tomorrowStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-12', $ctx['room102']);
    expect($stayDay->forCheckIn($tomorrowStay['unit'], $bd)->toDateString())->toBe('2026-06-11');

    Carbon::setTestNow(CarbonImmutable::parse('2026-06-12 01:00:00', 'Asia/Kuala_Lumpur'));
    expect($stayDay->isAuditPending($ctx['property'], $bd))->toBeFalse()
        ->and($stayDay->isAuditOverdue($ctx['property'], $bd))->toBeTrue()
        ->and($stayDay->forCheckIn($tomorrowStay['unit'], $bd)->toDateString())->toBe('2026-06-10');

    // 6. Late arrival catch-up: business date 2026-06-12, go-live 2026-06-10, stay arrived 2026-06-10 -> 2026-06-13.
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-12 10:00:00', 'UTC'));
    $ctx['businessDate']->update(['status' => 'closed', 'closed_at' => now()]);
    BusinessDate::factory()->for($ctx['property'])->create([
        'date' => '2026-06-12',
        'status' => 'open',
        'opened_at' => now(),
    ]);
    $room103 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '103', 'position' => 3]);
    $lateStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-13', $room103);
    $lateResult = app(CheckInUnit::class)($staff, $lateStay['unit']);

    expect($lateResult->isRefused())->toBeFalse();
    $nightIds = $lateStay['unit']->nights()->whereDate('date', '<', '2026-06-12')->pluck('id')->all();
    $postedKeys = FolioLine::query()
        ->where('property_id', $ctx['property']->id)
        ->whereIn('idempotency_key', array_map(static fn (int $id): string => 'night:'.$id, $nightIds))
        ->pluck('idempotency_key')
        ->all();
    expect($postedKeys)->toHaveCount(2);
});

test('check-in supports day-use, walk-in, group check-in, ended stay, nationality requirement, and atomic rollbacks', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-10 10:00:00', 'Asia/Kuala_Lumpur'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10', autoAssign: true, deposit: '100.00');
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    // 1. Day-use check-in posts day-use block and add-ons.
    $dayStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11');
    $dayStay['unit']->nights()->delete();
    $dayStay['unit']->forceFill(['stay_type' => StayType::DayUse, 'departure_date' => '2026-06-10', 'arrival_time' => '10:00', 'departure_time' => '14:00'])->save();
    UnitDayUse::query()->forceCreate([
        'reservation_unit_id' => $dayStay['unit']->id,
        'room_id' => $ctx['room101']->id,
        'date' => '2026-06-10',
        'starts_at' => '10:00:00',
        'ends_at' => '14:00:00',
        'hours' => 4,
        'amount' => '120.00',
    ]);
    $dayRes = app(CheckInUnit::class)($staff, $dayStay['unit']->refresh());
    expect($dayRes->isRefused())->toBeFalse()
        ->and(FolioLine::query()->where('property_id', $ctx['property']->id)->where('idempotency_key', 'dayuse:'.$dayStay['unit']->id)->exists())->toBeTrue();

    // 2. Foreign-only tax requires nationality; saving nationality during CheckInAndCollect succeeds.
    $tourismTax = Tax::query()
        ->where('property_id', $ctx['property']->id)
        ->where('foreign_guests_only', true)
        ->firstOrFail();
    $tourismTax->update(['enabled' => true, 'collect_at_check_in' => true]);

    $noNat = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room102'], nationality: null);
    expect(app(CheckInUnit::class)($staff, $noNat['unit'])->refusal)->toBe(UnitStayResult::REFUSAL_NATIONALITY_REQUIRED);

    // 3. Payment refusal (card without reference) rolls back check-in AND nationality save atomically.
    $failedPay = app(CheckInAndCollect::class)(
        $staff,
        $noNat['unit'],
        nationality: 'SG',
        collect: new CollectNowData(
            taxes: false,
            deposit: true,
            paymentMethodId: $ctx['cardMethod']->id,
            reference: null,
            idempotencyKey: (string) Str::uuid(),
        ),
    );
    expect($failedPay->isRefused())->toBeTrue()
        ->and($noNat['unit']->refresh()->status)->toBe(UnitStatus::Confirmed)
        ->and($noNat['guest']->refresh()->nationality_code)->toBeNull();

    // 4. Stale expected_total rolls back check-in atomically.
    $stalePay = app(CheckInAndCollect::class)(
        $staff,
        $noNat['unit'],
        nationality: 'SG',
        collect: new CollectNowData(
            taxes: false,
            deposit: true,
            paymentMethodId: $ctx['cashMethod']->id,
            reference: null,
            idempotencyKey: (string) Str::uuid(),
            expectedTotal: '999.00',
        ),
    );
    expect($stalePay->paymentRefusal)->toBe(UnitStayResult::REFUSAL_AMOUNT_CHANGED)
        ->and($noNat['unit']->refresh()->status)->toBe(UnitStatus::Confirmed);

    // 5. Undated add-on posting failure rolls back check-in atomically.
    $inactiveItem = ChargeItem::factory()->for($ctx['property'])->create(['active' => false]);
    $addonStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'], nationality: 'MY');
    UnitAddOn::query()->forceCreate([
        'reservation_unit_id' => $addonStay['unit']->id,
        'charge_item_id' => $inactiveItem->id,
        'quantity' => 1,
        'unit_amount' => '25.00',
        'service_date' => null,
    ]);
    $addonFail = app(CheckInUnit::class)($staff, $addonStay['unit']);
    expect($addonFail->isRefused())->toBeTrue()
        ->and($addonStay['unit']->refresh()->status)->toBe(UnitStatus::Confirmed);

    // 6. CheckInAndCollect with valid cash deposit succeeds and records SecurityDeposit.
    $tourismTax->update(['enabled' => false]);
    $paidOk = app(CheckInAndCollect::class)(
        $staff,
        $noNat['unit'],
        nationality: 'MY',
        collect: new CollectNowData(
            taxes: false,
            deposit: true,
            paymentMethodId: $ctx['cashMethod']->id,
            reference: null,
            idempotencyKey: (string) Str::uuid(),
            expectedTotal: '100.00',
        ),
    );
    expect($paidOk->isRefused())->toBeFalse()
        ->and($paidOk->payments)->toHaveCount(1)
        ->and((string) $paidOk->payments[0]->amount)->toBe('100.00');

    // 7. Walk-in check-in books and checks in atomically.
    $room104 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '104', 'position' => 4]);
    $walkInData = new NewBookingData(
        bookingSource: $ctx['walkInSource'],
        units: [new NewUnitData(
            roomTypeId: $ctx['roomType']->id,
            ratePlanId: $ctx['ratePlan']->id,
            arrivalDate: CarbonImmutable::parse('2026-06-10'),
            departureDate: CarbonImmutable::parse('2026-06-11'),
            adults: 1,
        )],
        guests: [new NewBookingGuestData(profile: ['full_name' => 'Walk In Guest', 'nationality_code' => 'MY'], unitIndex: 0)],
        picks: [new UnitPickData(unitIndex: 0, roomId: $room104->id)],
    );
    $walkIn = app(CheckInWalkIn::class)($staff, $ctx['property'], $walkInData, new WalkInCollectData(
        roomCharges: false,
        deposit: true,
        paymentMethodId: $ctx['cashMethod']->id,
        reference: null,
        expectedTotal: '100.00',
    ));
    expect($walkIn->isRefused())->toBeFalse()
        ->and($walkIn->reservation?->status)->toBe(ReservationStatus::InHouse)
        ->and($walkIn->collected)->toBe('100.00');

    // 8. Ended-stay check-in (arrived last night) + future arrival time refusal.
    $room105 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '105', 'position' => 5]);
    $ended = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-09', '2026-06-10', $room105);
    $futureTime = app(CheckInEndedStay::class)($staff, $ended['unit'], EndedStayChoice::ArrivedLastNight, '11:30');
    expect($futureTime->stay->refusal)->toBe(UnitStayResult::REFUSAL_ARRIVED_AT_IN_FUTURE);

    $validEnded = app(CheckInEndedStay::class)($staff, $ended['unit'], EndedStayChoice::ArrivedLastNight, '02:00');
    expect($validEnded->isRefused())->toBeFalse()
        ->and($ended['unit']->refresh()->status)->toBe(UnitStatus::CheckedIn);

    // 9. Group check-in (CheckInAllUnits) checks in eligible units.
    $room106 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '106', 'position' => 6]);
    $group = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $room106);
    $groupResults = app(CheckInAllUnits::class)($staff, $group['reservation'], [$group['unit']->id]);
    expect($groupResults[$group['unit']->id]->isRefused())->toBeFalse()
        ->and($group['unit']->refresh()->status)->toBe(UnitStatus::CheckedIn);
});

test('undo check-in restores confirmed status while preserving ledger, and refuses when night posted or too late', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10', autoAssign: false, deposit: '50.00');
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    Event::fake([StayCheckInUndone::class]);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101']);
    $checkedIn = app(CheckInAndCollect::class)($manager, $stay['unit'], collect: new CollectNowData(
        taxes: false,
        deposit: true,
        paymentMethodId: $ctx['cashMethod']->id,
        reference: null,
        idempotencyKey: (string) Str::uuid(),
    ));
    expect($checkedIn->isRefused())->toBeFalse();

    // Missing reason refused.
    expect(app(UndoCheckIn::class)($manager, $stay['unit']->refresh(), '   ')->refusal)
        ->toBe(UnitStayResult::REFUSAL_REASON_REQUIRED);

    // Valid undo restores Confirmed and keeps the deposit payment untouched.
    $undone = app(UndoCheckIn::class)($manager, $stay['unit']->refresh(), 'Checked in wrong room');
    expect($undone->isRefused())->toBeFalse()
        ->and($stay['unit']->refresh()->status)->toBe(UnitStatus::Confirmed)
        ->and($stay['unit']->checked_in_at)->toBeNull()
        ->and(Payment::query()->where('property_id', $ctx['property']->id)->count())->toBe(1);
    Event::assertDispatched(StayCheckInUndone::class, 1);

    // Re-check in and advance business date -> undo_too_late.
    app(CheckInUnit::class)($manager, $stay['unit']->refresh());
    $ctx['businessDate']->update(['opened_at' => now()->addHour()]);
    expect(app(UndoCheckIn::class)($manager, $stay['unit']->refresh(), 'Too late')->refusal)
        ->toBe(UnitStayResult::REFUSAL_UNDO_TOO_LATE);
});

test('check-in and assignment routes enforce permissions, property isolation, and reject malformed input without 500', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $housekeeping = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Housekeeping);
    $frontDesk = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::FrontDesk);
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101']);

    // Missing permission -> 403.
    $this->actingAs($housekeeping)
        ->postJson(route('reservations.units.check-in', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertForbidden();

    // Front desk lacks undo-check-in -> 403.
    $this->actingAs($frontDesk)
        ->postJson(route('reservations.units.undo-check-in', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]), ['reason' => 'Mistake'])
        ->assertForbidden();

    // Foreign property -> 404.
    $this->actingAs($manager)
        ->postJson(route('reservations.units.check-in', ['property' => $otherProperty, 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertNotFound();

    // Malformed IDs and inputs never cause 500.
    $this->actingAs($manager)
        ->postJson("/p/{$ctx['property']->code}/reservations/abc/units/99999999999999999999/check-in")
        ->assertNotFound();

    $this->actingAs($manager)
        ->postJson(route('reservations.units.check-in', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]), [
            'collect_now' => true,
            'payment_method_id' => 'abc',
            'expected_total' => '1e99999999',
            'ended_stay_choice' => ['not-a-string'],
        ])
        ->assertUnprocessable();

    // Valid HTTP check-in preview and check-in.
    $this->actingAs($frontDesk)
        ->postJson(route('reservations.units.check-in-preview', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertOk()
        ->assertJsonPath('room', '101');

    $this->actingAs($frontDesk)
        ->post(route('reservations.units.check-in', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertRedirect();

    expect($stay['unit']->refresh()->status)->toBe(UnitStatus::CheckedIn);
});

test('concurrent room assignment and check-in across two PostgreSQL connections allow only one winner', function (): void {
    $database = (string) config('database.connections.pgsql.database');
    config(['database.connections.pgsql_direct_fd' => config('database.connections.pgsql')]);
    $direct = DB::connection('pgsql_direct_fd');

    $previousDefault = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_direct_fd');

    try {
        $ctx = FrontDeskTestHelper::setupProperty('2026-06-10', autoAssign: false);
        $stayA = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');
        $stayB = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');
    } finally {
        DB::setDefaultConnection($previousDefault);
    }

    $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$unit = App\Models\Reservations\ReservationUnit::query()->findOrFail((int) $argv[1]);
$room = App\Models\Rooms\Room::query()->findOrFail((int) $argv[2]);
$barrierFile = $argv[3];

file_put_contents($barrierFile, '1', FILE_APPEND | LOCK_EX);
$deadline = microtime(true) + 5.0;
while (strlen((string) file_get_contents($barrierFile)) < 2 && microtime(true) < $deadline) {
    usleep(5000);
}

$result = $app->make(App\Actions\Reservations\AssignRoom::class)(null, $unit, $room);
echo $result->isRefused() ? 'REFUSED:'.$result->refusal : 'ASSIGNED';
PHP;

    $barrierFile = tempnam(sys_get_temp_dir(), 'rm_assign_barrier_');
    expect($barrierFile)->toBeString();

    try {
        $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'DB_DATABASE' => $database]);
        $p1 = new Process([PHP_BINARY, '-r', $script, (string) $stayA['unit']->id, (string) $ctx['room101']->id, (string) $barrierFile], base_path(), $env);
        $p2 = new Process([PHP_BINARY, '-r', $script, (string) $stayB['unit']->id, (string) $ctx['room101']->id, (string) $barrierFile], base_path(), $env);
        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $results = [trim($p1->getOutput()), trim($p2->getOutput())];
        sort($results);

        expect($p1->isSuccessful())->toBeTrue($p1->getErrorOutput())
            ->and($p2->isSuccessful())->toBeTrue($p2->getErrorOutput())
            ->and($results)->toBe(['ASSIGNED', 'REFUSED:room_not_free']);
    } finally {
        @unlink((string) $barrierFile);
        $pid = $ctx['property']->id;
        $direct->table('activity_log')->where('property_id', $pid)->delete();
        $direct->table('unit_nights')->whereIn('reservation_unit_id', [$stayA['unit']->id, $stayB['unit']->id])->delete();
        $direct->table('unit_guests')->whereIn('reservation_unit_id', [$stayA['unit']->id, $stayB['unit']->id])->delete();
        $direct->table('reservation_units')->where('property_id', $pid)->delete();
        $direct->table('reservations')->where('property_id', $pid)->delete();
        $direct->table('guests')->where('property_id', $pid)->delete();
        $direct->table('rates')->where('property_id', $pid)->delete();
        $direct->table('rate_plan_room_types')->where('rate_plan_id', $ctx['ratePlan']->id)->delete();
        $direct->table('rate_plans')->where('property_id', $pid)->delete();
        $direct->table('room_statuses')->whereIn('room_id', [$ctx['room101']->id, $ctx['room102']->id])->delete();
        $direct->table('rooms')->where('property_id', $pid)->delete();
        $direct->table('room_types')->where('property_id', $pid)->delete();
        $direct->table('room_groups')->where('property_id', $pid)->delete();
        $direct->table('booking_sources')->where('property_id', $pid)->delete();
        $direct->table('business_dates')->where('property_id', $pid)->delete();
        $direct->table('payment_methods')->where('property_id', $pid)->delete();
        $direct->table('taxes')->where('property_id', $pid)->delete();
        $direct->table('charge_items')->where('property_id', $pid)->delete();
        $direct->table('discounts')->where('property_id', $pid)->delete();
        $direct->table('room_revenue_policies')->where('property_id', $pid)->delete();
        $direct->table('transaction_code_versions')->whereIn('transaction_code_id', $direct->table('transaction_codes')->where('property_id', $pid)->pluck('id'))->delete();
        $direct->table('transaction_codes')->where('property_id', $pid)->delete();
        $direct->table('roles')->where('property_id', $pid)->delete();
        $direct->table('property_age_groups')->where('property_id', $pid)->delete();
        $direct->table('property_settings')->where('property_id', $pid)->delete();
        $direct->table('properties')->where('id', $pid)->delete();
    }
});
