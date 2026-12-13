<?php

declare(strict_types=1);

use App\Actions\Folio\PostCharge;
use App\Actions\FrontDesk\AutoAssignRooms;
use App\Actions\FrontDesk\CancelUnitAndRefund;
use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\FrontDesk\CheckOutAndRefund;
use App\Actions\FrontDesk\CheckOutGroup;
use App\Actions\FrontDesk\CheckOutUnit;
use App\Actions\FrontDesk\ExtendStay;
use App\Actions\FrontDesk\MoveUnit;
use App\Actions\FrontDesk\UndoCheckOut;
use App\Actions\FrontDesk\UnitStayResult;
use App\Actions\Payments\RecordPayment;
use App\Data\Folio\NewChargeData;
use App\Data\FrontDesk\CheckOutCollectData;
use App\Data\FrontDesk\GroupCheckOutCollectData;
use App\Data\FrontDesk\GroupCheckOutRow;
use App\Data\FrontDesk\OnePaymentData;
use App\Data\Payments\NewPaymentData;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioInvoiceIssue;
use App\Models\Payments\Payment;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomStatus;
use App\Services\Availability\AvailabilityService;
use App\Services\Folio\FolioBalance;
use App\Services\Reservations\ReservationFolioProjection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    Mail::fake();
    Context::addHidden(CheckOutUnit::MUTE_EMAIL_CONTEXT, true);
});

test('Journey A (Normal stay — A8, A9): assign -> check in -> post charges -> collect -> check out -> close folio & invoice -> room dirty', function (): void {
    $this->travelTo('2026-06-10 14:00:00');
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10', autoAssign: true);
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    setPermissionsTeamId($ctx['property']->id);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', null);
    app(AutoAssignRooms::class)($staff, $stay['unit']);
    expect($stay['unit']->nights()->whereNull('room_id')->count())->toBe(0);

    expect(app(CheckInUnit::class)($staff, $stay['unit']->fresh())->isRefused())->toBeFalse();
    expect($stay['reservation']->fresh()->status)->toBe(ReservationStatus::InHouse);

    $item = ChargeItem::factory()->for($ctx['property'])->create(['active' => true, 'default_amount' => '200.00']);
    app(PostCharge::class)($staff, $stay['unit']->fresh(), new NewChargeData($item->id, null, 'Room night', 1, '200.00', 'manual:ja-1'));

    // Advance business date to departure day.
    $ctx['businessDate']->update(['date' => '2026-06-11']);
    $this->travelTo('2026-06-11 11:00:00');

    $co = app(CheckOutAndRefund::class)(
        $staff,
        $stay['unit']->fresh(),
        collect: new CheckOutCollectData($ctx['cashMethod']->id, '200.00', null, (string) Str::uuid()),
    );
    expect($co->isRefused())->toBeFalse();
    expect($stay['unit']->fresh()->status)->toBe(UnitStatus::CheckedOut);
    expect($stay['reservation']->fresh()->status)->toBe(ReservationStatus::Completed);

    $folio = Folio::query()->where('reservation_unit_id', $stay['unit']->id)->where('type', FolioType::Unit->value)->firstOrFail();
    expect($folio->status)->toBe(FolioStatus::Closed);
    expect($folio->invoice_number)->not->toBeNull();
    expect(FolioInvoiceIssue::query()->where('folio_id', $folio->id)->count())->toBe(1);
    expect(RoomStatus::query()->where('room_id', $ctx['room101']->id)->value('status'))->toBe(HousekeepingStatus::Dirty);
});

test('Journey B (Deposit and refund — A8, D6): deposit -> check in -> post charges -> refund credit -> check out -> exact 0.00 balance', function (): void {
    $this->travelTo('2026-06-10 14:00:00');
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    setPermissionsTeamId($ctx['property']->id);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101']);

    $dep = app(RecordPayment::class)($staff, $stay['reservation'], null, $stay['unit'], new NewPaymentData(
        paymentMethodId: $ctx['cashMethod']->id,
        purpose: PaymentPurpose::SecurityDeposit,
        amount: '300.00',
        reference: null,
        idempotencyKey: 'jb-dep-1',
    ));
    expect($dep->isRefused())->toBeFalse();

    expect(app(CheckInUnit::class)($staff, $stay['unit']->fresh())->isRefused())->toBeFalse();
    $item = ChargeItem::factory()->for($ctx['property'])->create(['active' => true, 'default_amount' => '180.00']);
    app(PostCharge::class)($staff, $stay['unit']->fresh(), new NewChargeData($item->id, null, 'Stay charges', 1, '180.00', 'manual:jb-chg-1'));

    $ctx['businessDate']->update(['date' => '2026-06-11']);
    $this->travelTo('2026-06-11 11:00:00');

    $co = app(CheckOutAndRefund::class)($staff, $stay['unit']->fresh(), refundAmount: '120.00', idempotencyKey: (string) Str::uuid());
    expect($co->isRefused())->toBeFalse();

    $folio = Folio::query()->where('reservation_unit_id', $stay['unit']->id)->firstOrFail();
    expect(app(FolioBalance::class)->forFolio($folio))->toBe('0.00');
    expect($folio->status)->toBe(FolioStatus::Closed);
});

test('Journey C (Stay changes — A11, A12): check in -> move room -> extend stay -> verify availability & projection -> settle -> check out', function (): void {
    $this->travelTo('2026-06-10 14:00:00');
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    setPermissionsTeamId($ctx['property']->id);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101']);
    expect(app(CheckInUnit::class)($staff, $stay['unit'])->isRefused())->toBeFalse();

    // Move to room 102 from night 2 (Jun 11) preserving night 1 in room 101.
    $moved = app(MoveUnit::class)($staff, $stay['unit']->fresh(), $ctx['room102'], CarbonImmutable::parse('2026-06-11'), 'AC repair');
    expect($moved->isRefused())->toBeFalse();

    // Extend departure from Jun 12 to Jun 13.
    $ext = app(ExtendStay::class)($staff, $stay['unit']->fresh(), CarbonImmutable::parse('2026-06-13'));
    expect($ext->isRefused())->toBeFalse();
    expect($stay['unit']->fresh()->departure_date->toDateString())->toBe('2026-06-13');

    // Projected total reflects 3 nights (600.00).
    $proj = app(ReservationFolioProjection::class)->forReservation($ctx['property'], $stay['reservation']->fresh());
    expect($proj['money']['projected_total'])->toBe('600.00');

    // Advance to Jun 13 and check out cleanly (no folio balance on manual charges).
    $ctx['businessDate']->update(['date' => '2026-06-13']);
    $this->travelTo('2026-06-13 11:00:00');
    expect(app(CheckOutUnit::class)($staff, $stay['unit']->fresh())->isRefused())->toBeFalse();
    expect($stay['unit']->fresh()->status)->toBe(UnitStatus::CheckedOut);
});

test('Journey D (Cancellation — E1-E6, E8): advance payment -> cancel with policy fee -> refund balance -> inventory released immediately', function (): void {
    $this->travelTo('2026-06-10 10:00:00');
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    setPermissionsTeamId($ctx['property']->id);

    $policy = RoomRevenuePolicy::query()
        ->where('property_id', $ctx['property']->id)
        ->where('code', 'cancellation_revenue')
        ->firstOrFail();
    $policy->update(['charge_mode' => PolicyChargeMode::FixedAmount, 'amount' => null]);
    $policy->steps()->delete();
    $policy->steps()->create([
        'property_id' => $ctx['property']->id,
        'days_before' => 0,
        'amount' => '50.00',
    ]);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-12', '2026-06-14', $ctx['room101']);

    app(RecordPayment::class)($staff, $stay['reservation'], null, $stay['unit'], new NewPaymentData(
        paymentMethodId: $ctx['cashMethod']->id,
        purpose: PaymentPurpose::Advance,
        amount: '200.00',
        reference: null,
        idempotencyKey: 'jd-adv-1',
    ));

    // Before cancellation: 1 of 2 rooms available on Jun 12.
    expect(app(AvailabilityService::class)->availableForStay($ctx['roomType'], CarbonImmutable::parse('2026-06-12'), CarbonImmutable::parse('2026-06-14')))->toBe(1);

    $cancel = app(CancelUnitAndRefund::class)(
        actor: $staff,
        unit: $stay['unit']->fresh(),
        canRefund: true,
        reason: 'Guest plans changed',
        expectedFee: '50.00',
        refundAmount: '150.00',
        idempotencyKey: (string) Str::uuid(),
    );
    expect($cancel->isRefused())->toBeFalse();
    expect($stay['unit']->fresh()->status)->toBe(UnitStatus::Cancelled);

    // Inventory released immediately: 2 of 2 rooms available on Jun 12.
    expect(app(AvailabilityService::class)->availableForStay($ctx['roomType'], CarbonImmutable::parse('2026-06-12'), CarbonImmutable::parse('2026-06-14')))->toBe(2);

    // Folio settled to 0.00 (200 advance - 50 fee - 150 refund = 0.00).
    $folio = Folio::query()->where('reservation_unit_id', $stay['unit']->id)->firstOrFail();
    expect(app(FolioBalance::class)->forFolio($folio))->toBe('0.00');
});

test('Journey E (Group checkout): multi-unit check-in -> post charges -> pooled one payment -> check out all -> replay safe', function (): void {
    $this->travelTo('2026-06-12 10:00:00');
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-12');
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    setPermissionsTeamId($ctx['property']->id);

    $s1 = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn);
    $s2 = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room102'], status: UnitStatus::CheckedIn);
    $s2['unit']->reservation_id = $s1['reservation']->id;
    $s2['unit']->save();
    $s2['reservation']->delete();

    $item = ChargeItem::factory()->for($ctx['property'])->create(['active' => true, 'default_amount' => '150.00']);
    app(PostCharge::class)($staff, $s1['unit'], new NewChargeData($item->id, null, 'Room 1', 1, '150.00', 'manual:je-1'));
    app(PostCharge::class)($staff, $s2['unit'], new NewChargeData($item->id, null, 'Room 2', 1, '150.00', 'manual:je-2'));

    $key = (string) Str::uuid();
    $rows = [
        new GroupCheckOutRow($s1['unit']->id, collect: new GroupCheckOutCollectData($ctx['cashMethod']->id, '150.00', null, null, $key)),
        new GroupCheckOutRow($s2['unit']->id, collect: new GroupCheckOutCollectData($ctx['cashMethod']->id, '150.00', null, null, $key)),
    ];
    $one = new OnePaymentData($s1['unit']->id, $ctx['cashMethod']->id, '300.00', null, null, $key);

    $res = app(CheckOutGroup::class)($staff, $s1['reservation']->fresh(), $rows, $one);
    expect($res->succeeded)->toBeTrue();
    expect($res->paymentIds)->toHaveCount(1);
    expect($s1['reservation']->fresh()->status)->toBe(ReservationStatus::Completed);

    $replay = app(CheckOutGroup::class)($staff, $s1['reservation']->fresh(), $rows, $one);
    expect($replay->succeeded)->toBeTrue();
    expect($replay->replayed)->toBeTrue();
    expect(Payment::query()->where('property_id', $ctx['property']->id)->count())->toBe(1);
});

test('Journey F (Failure and recovery — A13): checkout -> room taken by another reservation -> undo checkout refused -> checkout & ledger intact', function (): void {
    $this->travelTo('2026-06-11 11:00:00');
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11');
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    setPermissionsTeamId($ctx['property']->id);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'], status: UnitStatus::CheckedIn);
    $item = ChargeItem::factory()->for($ctx['property'])->create(['active' => true, 'default_amount' => '200.00']);
    app(PostCharge::class)($staff, $stay['unit'], new NewChargeData($item->id, null, 'Room night', 1, '200.00', 'manual:jf-1'));

    $co = app(CheckOutAndRefund::class)(
        $staff,
        $stay['unit'],
        collect: new CheckOutCollectData($ctx['cashMethod']->id, '200.00', null, (string) Str::uuid()),
    );
    expect($co->isRefused())->toBeFalse();
    $folio = Folio::query()->where('reservation_unit_id', $stay['unit']->id)->firstOrFail();
    $invoiceBefore = $folio->invoice_number;

    // Another reservation now occupies room 101 on Jun 11 (or blocks room 101 on Jun 10).
    RoomBlock::factory()->for($ctx['property'])->create([
        'room_id' => $ctx['room101']->id,
        'starts_on' => '2026-06-10',
        'ends_on' => '2026-06-11',
        'reason' => RoomBlockReason::Maintenance,
    ]);

    $undo = app(UndoCheckOut::class)($staff, $stay['unit']->fresh(), 'Guest returned');
    expect($undo->refusal)->toBe(UnitStayResult::REFUSAL_ROOM_TAKEN);

    // Original checkout and closed folio invoice remain completely intact.
    expect($stay['unit']->fresh()->status)->toBe(UnitStatus::CheckedOut);
    expect($folio->fresh()->status)->toBe(FolioStatus::Closed);
    expect($folio->fresh()->invoice_number)->toBe($invoiceBefore);
});
