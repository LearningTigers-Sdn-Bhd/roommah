<?php

declare(strict_types=1);

use App\Actions\FrontDesk\CancelUnit;
use App\Actions\FrontDesk\CancelUnitAndRefund;
use App\Actions\FrontDesk\ChangeGroupDates;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\FrontDesk\ExtendDepartureTime;
use App\Actions\FrontDesk\ExtendStay;
use App\Actions\FrontDesk\MarkNoShow;
use App\Actions\FrontDesk\MoveUnit;
use App\Actions\FrontDesk\ReinstateUnit;
use App\Actions\FrontDesk\UnitStayResult;
use App\Actions\Payments\RecordPayment;
use App\Actions\Reservations\AssignmentResult;
use App\Data\Payments\NewPaymentData;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\Tax;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Reservations\ReservationFolioProjection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('stay date changes extend, shorten, preserve overrides, refuse unavailable extensions, and roll back partial group failures', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10', autoAssign: false);
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101']);
    // Set an override price on night 1 (2026-06-10).
    $stay['unit']->nights()->whereDate('date', '2026-06-10')->update(['override_amount' => '150.00', 'amount' => '150.00']);

    // Extend by 1 night (to 2026-06-13) -> keeps night 1 override, prices added night at 200.00.
    $extended = app(ExtendStay::class)($manager, $stay['unit'], CarbonImmutable::parse('2026-06-13'));
    expect($extended->isRefused())->toBeFalse()
        ->and($stay['unit']->refresh()->departure_date->toDateString())->toBe('2026-06-13')
        ->and($stay['unit']->nights()->count())->toBe(3)
        ->and((string) $stay['unit']->nights()->whereDate('date', '2026-06-10')->value('amount'))->toBe('150.00')
        ->and((string) $stay['unit']->nights()->whereDate('date', '2026-06-12')->value('amount'))->toBe('200.00');

    // Shorten back to 2026-06-12 -> removes 2026-06-12 night.
    $shortened = app(ChangeUnitDates::class)($manager, $stay['unit'], CarbonImmutable::parse('2026-06-10'), CarbonImmutable::parse('2026-06-12'));
    expect($shortened->isRefused())->toBeFalse()
        ->and($stay['unit']->refresh()->nights()->count())->toBe(2);

    // Booking summary projection stays consistent with 2 nights (150 + 200 = 350 net).
    $summary = app(ReservationFolioProjection::class)->forReservation($ctx['property'], $stay['reservation']->refresh());
    expect($summary['money']['projection_incomplete'])->toBeFalse();

    // Occupy all rooms on 2026-06-14 so extending to 2026-06-15 is unavailable.
    FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-14', '2026-06-15', $ctx['room101']);
    FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-14', '2026-06-15', $ctx['room102']);

    $soldOut = app(ExtendStay::class)($manager, $stay['unit'], CarbonImmutable::parse('2026-06-15'));
    expect($soldOut->refusal)->toBe(UnitStayResult::REFUSAL_NOT_AVAILABLE);

    // Group date change partial failure rolls back every unit atomically (unit A is Confirmed, unit B is CheckedIn and cannot shorten).
    $unitB = ReservationUnit::factory()->for($ctx['property'])->for($stay['reservation'])->create([
        'room_type_id' => $ctx['roomType']->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'stay_type' => StayType::Overnight,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-13',
        'status' => UnitStatus::CheckedIn,
        'checked_in_at' => now(),
        'adults' => 1,
    ]);
    $groupFail = app(ChangeGroupDates::class)(
        $manager,
        $stay['reservation'],
        [$stay['unit']->id, $unitB->id],
        null,
        CarbonImmutable::parse('2026-06-11'),
    );
    expect($groupFail->isRefused())->toBeTrue()
        ->and($stay['unit']->refresh()->departure_date->toDateString())->toBe('2026-06-12')
        ->and($unitB->refresh()->departure_date->toDateString())->toBe('2026-06-13');
});

test('room move preserves earlier nights and prices, allows first assignment without reason, and refuses invalid moves', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11', autoAssign: false);
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    // 1. First assignment without reason succeeds.
    $unassigned = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-13');
    $firstAssign = app(MoveUnit::class)($manager, $unassigned['unit'], $ctx['room101'], CarbonImmutable::parse('2026-06-11'), '');
    expect($firstAssign->isRefused())->toBeFalse()
        ->and($unassigned['unit']->nights()->pluck('room_id')->unique()->all())->toBe([$ctx['room101']->id]);

    // 2. Reassignment without reason refused.
    $noReason = app(MoveUnit::class)($manager, $unassigned['unit'], $ctx['room102'], CarbonImmutable::parse('2026-06-12'), '   ');
    expect($noReason->refusal)->toBe(AssignmentResult::REFUSAL_REASON_REQUIRED);

    // 3. Reassignment from night 2 preserves night 1 room and booked prices.
    $moved = app(MoveUnit::class)($manager, $unassigned['unit'], $ctx['room102'], CarbonImmutable::parse('2026-06-12'), 'AC noise');
    expect($moved->isRefused())->toBeFalse()
        ->and($unassigned['unit']->nights()->whereDate('date', '2026-06-11')->value('room_id'))->toBe($ctx['room101']->id)
        ->and($unassigned['unit']->nights()->whereDate('date', '2026-06-12')->value('room_id'))->toBe($ctx['room102']->id);

    // 4. Move to incompatible room type (not linked to rate plan) refused.
    $otherType = RoomType::factory()->for($ctx['property'])->create(['name' => 'Suite', 'sell_unit' => SellUnit::Room]);
    $suiteRoom = Room::factory()->for($ctx['property'])->for($otherType)->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => 'S1']);
    expect(app(MoveUnit::class)($manager, $unassigned['unit'], $suiteRoom, CarbonImmutable::parse('2026-06-11'), 'Upgrade')->refusal)
        ->toBe(AssignmentResult::REFUSAL_ROOM_TYPE_NOT_ALLOWED);

    // 5. Move to occupied room refused.
    $other = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-12', $ctx['room102']);
    expect(app(MoveUnit::class)($manager, $other['unit'], $ctx['room101'], CarbonImmutable::parse('2026-06-11'), 'Switch')->refusal)
        ->toBe(AssignmentResult::REFUSAL_ROOM_NOT_FREE);
});

test('late checkout, cancellation with fee and refund, no-show, and reinstatement enforce all rules', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11', autoAssign: false);
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    // 1. Late checkout with fixed fee and waiver.
    RoomRevenuePolicy::query()
        ->where('property_id', $ctx['property']->id)
        ->where('code', SystemTransactionCode::LateCheckoutRevenue->value)
        ->update(['charge_mode' => PolicyChargeMode::FixedAmount->value, 'amount' => '40.00']);

    $inHouse = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'], status: UnitStatus::CheckedIn);
    $inHouse['unit']->forceFill(['departure_time' => '11:00:00'])->save();

    $staleFee = app(ExtendDepartureTime::class)($manager, $inHouse['unit'], '14:00', expectedFee: '10.00');
    expect($staleFee->refusal)->toBe(UnitStayResult::REFUSAL_FEE_CHANGED);

    $lateOk = app(ExtendDepartureTime::class)($manager, $inHouse['unit'], '14:00', expectedFee: '40.00');
    expect($lateOk->isRefused())->toBeFalse()
        ->and($inHouse['unit']->refresh()->departure_time)->toBe('14:00:00')
        ->and(FolioLine::query()->where('property_id', $ctx['property']->id)->where('idempotency_key', 'late_checkout:'.$inHouse['unit']->id.':1')->exists())->toBeTrue();

    // Waiver requires reason, succeeds with reason.
    expect(app(ExtendDepartureTime::class)($manager, $inHouse['unit'], '16:00', doNotCharge: true, reason: null)->refusal)
        ->toBe(UnitStayResult::REFUSAL_REASON_REQUIRED);
    expect(app(ExtendDepartureTime::class)($manager, $inHouse['unit'], '16:00', doNotCharge: true, reason: 'VIP guest')->isRefused())->toBeFalse();

    // 2. Cancellation with policy fee + tax, advance refund, rollback on over-refund, immediate room release, and add-on handling.
    $cancelPolicy = RoomRevenuePolicy::query()
        ->where('property_id', $ctx['property']->id)
        ->where('code', SystemTransactionCode::CancellationRevenue->value)
        ->firstOrFail();
    $cancelPolicy->update(['charge_mode' => PolicyChargeMode::FixedAmount->value, 'amount' => null, 'applies_to' => PolicyScope::OneCharge->value]);
    $cancelPolicy->steps()->forceCreate(['property_id' => $ctx['property']->id, 'days_before' => 3, 'amount' => '50.00']);

    $cancelStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-12', '2026-06-14', $ctx['room102']);
    $item = ChargeItem::factory()->for($ctx['property'])->create(['active' => true, 'default_amount' => '30.00']);
    $unpostedAddOn = UnitAddOn::query()->forceCreate([
        'reservation_unit_id' => $cancelStay['unit']->id,
        'charge_item_id' => $item->id,
        'quantity' => 1,
        'unit_amount' => '30.00',
        'service_date' => '2026-06-12',
    ]);
    app(RecordPayment::class)($manager, $cancelStay['reservation'], null, $cancelStay['unit'], new NewPaymentData(
        $ctx['cashMethod']->id,
        PaymentPurpose::Advance,
        '200.00',
        null,
        (string) Str::uuid(),
    ));

    // Over-refund rolls back the entire cancellation!
    $failedCancel = app(CancelUnitAndRefund::class)(
        $manager,
        $cancelStay['unit'],
        canRefund: true,
        expectedFee: '50.00',
        removeAddOns: true,
        refundAmount: '500.00',
        idempotencyKey: (string) Str::uuid(),
    );
    expect($failedCancel->refusal)->toBe('refund_exceeds_payment')
        ->and($cancelStay['unit']->refresh()->status)->toBe(UnitStatus::Confirmed)
        ->and(UnitAddOn::query()->whereKey($unpostedAddOn->id)->exists())->toBeTrue();

    // Valid cancel + partial refund releases room immediately and removes unposted add-on.
    $okCancel = app(CancelUnitAndRefund::class)(
        $manager,
        $cancelStay['unit'],
        canRefund: true,
        expectedFee: '50.00',
        removeAddOns: true,
        refundAmount: '100.00',
        idempotencyKey: (string) Str::uuid(),
    );
    expect($okCancel->isRefused())->toBeFalse()
        ->and($cancelStay['unit']->refresh()->status)->toBe(UnitStatus::Cancelled)
        ->and($cancelStay['unit']->nights()->whereNotNull('room_id')->exists())->toBeFalse()
        ->and(UnitAddOn::query()->whereKey($unpostedAddOn->id)->exists())->toBeFalse()
        ->and(FolioLine::query()->where('property_id', $ctx['property']->id)->where('idempotency_key', 'cancel:'.$cancelStay['unit']->id.':1')->exists())->toBeTrue();

    // 3. Reinstate succeeds when inventory available, and a second cancellation uses fresh key `cancel:{id}:2`.
    $reinstated = app(ReinstateUnit::class)($manager, $cancelStay['unit']->refresh(), 'Guest changed mind');
    expect($reinstated->isRefused())->toBeFalse()
        ->and($cancelStay['unit']->refresh()->status)->toBe(UnitStatus::Confirmed);

    $cancelAgain = app(CancelUnit::class)($manager, $cancelStay['unit']->refresh(), expectedFee: '50.00');
    expect($cancelAgain->isRefused())->toBeFalse()
        ->and(FolioLine::query()->where('property_id', $ctx['property']->id)->where('idempotency_key', 'cancel:'.$cancelStay['unit']->id.':2')->exists())->toBeTrue();

    // 4. Premature no-show (before arrival date) refused; on arrival date succeeds.
    $futureStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-15', '2026-06-16', $ctx['room102']);
    expect(app(MarkNoShow::class)($manager, $futureStay['unit'])->refusal)->toBe(UnitStayResult::REFUSAL_ARRIVAL_NOT_REACHED);

    $todayStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-12', $ctx['room102']);
    expect(app(MarkNoShow::class)($manager, $todayStay['unit'])->isRefused())->toBeFalse()
        ->and($todayStay['unit']->refresh()->status)->toBe(UnitStatus::NoShow);
});

test('stay change and cancellation routes enforce permissions, property isolation, and reject malformed input without 500', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11');
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $housekeeping = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Housekeeping);
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-13', $ctx['room101']);

    $this->actingAs($housekeeping)
        ->postJson(route('reservations.units.cancel', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertForbidden();

    $this->actingAs($manager)
        ->postJson(route('reservations.units.cancel', ['property' => $otherProperty, 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertNotFound();

    $this->actingAs($manager)
        ->putJson(route('reservations.units.dates', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]), [
            'arrival_date' => 'not-a-date',
            'departure_date' => '2026-99-99',
        ])
        ->assertUnprocessable();
});

test('concurrent room moves to the same target room across two PostgreSQL connections allow only one winner', function (): void {
    $database = (string) config('database.connections.pgsql.database');
    config(['database.connections.pgsql_direct_mv' => config('database.connections.pgsql')]);
    $direct = DB::connection('pgsql_direct_mv');

    $previousDefault = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_direct_mv');

    try {
        $ctx = FrontDeskTestHelper::setupProperty('2026-06-11', autoAssign: false);
        $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);
        $room103 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '103', 'position' => 3]);
        $stayA = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-13', $ctx['room101']);
        $stayB = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-13', $ctx['room102']);
    } finally {
        DB::setDefaultConnection($previousDefault);
    }

    $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$actor = App\Models\User::query()->findOrFail((int) $argv[1]);
$unit = App\Models\Reservations\ReservationUnit::query()->findOrFail((int) $argv[2]);
$room = App\Models\Rooms\Room::query()->findOrFail((int) $argv[3]);
$barrierFile = $argv[4];

file_put_contents($barrierFile, '1', FILE_APPEND | LOCK_EX);
$deadline = microtime(true) + 5.0;
while (strlen((string) file_get_contents($barrierFile)) < 2 && microtime(true) < $deadline) {
    usleep(5000);
}

$result = $app->make(App\Actions\FrontDesk\MoveUnit::class)($actor, $unit, $room, Carbon\CarbonImmutable::parse('2026-06-11'), 'Guest request');
echo $result->isRefused() ? 'REFUSED:'.$result->refusal : 'MOVED';
PHP;

    $barrierFile = tempnam(sys_get_temp_dir(), 'rm_mv_barrier_');
    expect($barrierFile)->toBeString();

    try {
        $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'DB_DATABASE' => $database]);
        $p1 = new Process([PHP_BINARY, '-r', $script, (string) $manager->id, (string) $stayA['unit']->id, (string) $room103->id, (string) $barrierFile], base_path(), $env);
        $p2 = new Process([PHP_BINARY, '-r', $script, (string) $manager->id, (string) $stayB['unit']->id, (string) $room103->id, (string) $barrierFile], base_path(), $env);
        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $results = [trim($p1->getOutput()), trim($p2->getOutput())];
        sort($results);

        expect($p1->isSuccessful())->toBeTrue($p1->getErrorOutput())
            ->and($p2->isSuccessful())->toBeTrue($p2->getErrorOutput())
            ->and($results)->toBe(['MOVED', 'REFUSED:room_not_free']);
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
        $direct->table('room_statuses')->whereIn('room_id', [$ctx['room101']->id, $ctx['room102']->id, $room103->id])->delete();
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
        $direct->table('model_has_roles')->where('property_id', $pid)->delete();
        $direct->table('property_memberships')->where('property_id', $pid)->delete();
        $direct->table('roles')->where('property_id', $pid)->delete();
        $direct->table('property_age_groups')->where('property_id', $pid)->delete();
        $direct->table('property_settings')->where('property_id', $pid)->delete();
        $direct->table('properties')->where('id', $pid)->delete();
        $direct->table('users')->where('id', $manager->id)->delete();
    }
});
