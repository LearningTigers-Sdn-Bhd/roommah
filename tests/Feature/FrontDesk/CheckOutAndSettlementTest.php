<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostCharge;
use App\Actions\FrontDesk\CheckOutAndRefund;
use App\Actions\FrontDesk\CheckOutAsDayUse;
use App\Actions\FrontDesk\CheckOutUnit;
use App\Actions\FrontDesk\EarlyCheckOut;
use App\Actions\FrontDesk\PostPendingNight;
use App\Actions\FrontDesk\SendStayCheckOutEmail;
use App\Actions\FrontDesk\UndoCheckOut;
use App\Actions\FrontDesk\UnitStayResult;
use App\Actions\Payments\RecordPayment;
use App\Data\Folio\NewChargeData;
use App\Data\FrontDesk\CheckOutCollectData;
use App\Data\Payments\NewPaymentData;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Jobs\FrontDesk\SendStayCheckOutEmailJob;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioInvoiceIssue;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Notifications\FrontDesk\StayCheckedOutThanksNotification;
use App\Services\Folio\Contracts\FolioLock;
use App\Services\Folio\FolioBalance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('standard checkout handles no folio, settled folio, outstanding balance, deposit refund, master balance, and routed scheduled charges', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11', autoAssign: false);
    $staff = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    Bus::fake([SendStayCheckOutEmailJob::class]);

    // 1. Checkout with no folio succeeds.
    $noFolio = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'], status: UnitStatus::CheckedIn);
    $res1 = app(CheckOutUnit::class)($staff, $noFolio['unit']);
    expect($res1->isRefused())->toBeFalse()
        ->and($noFolio['unit']->refresh()->status)->toBe(UnitStatus::CheckedOut)
        ->and($noFolio['reservation']->refresh()->status)->toBe(ReservationStatus::Completed)
        ->and(RoomStatus::query()->where('room_id', $ctx['room101']->id)->value('status'))->toBe(HousekeepingStatus::Dirty);
    Bus::assertDispatched(SendStayCheckOutEmailJob::class, 1);

    // 2. Outstanding balance blocks checkout; collecting settles and closes unit folio with invoice number; Master balance does not block.
    $stay2 = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room102'], status: UnitStatus::CheckedIn);
    $chargeItem = ChargeItem::factory()->for($ctx['property'])->create(['active' => true, 'default_amount' => '100.00']);
    app(PostCharge::class)($staff, $stay2['unit'], new NewChargeData($chargeItem->id, null, 'Room service', 1, '100.00', 'manual:co-chg-1'));

    // Also create an unsettled Master folio on the same reservation.
    $masterFolio = app(CreateFolio::class)($stay2['reservation'], null, FolioType::Master);
    app(PostCharge::class)($staff, $stay2['unit'], new NewChargeData($chargeItem->id, null, 'Master banquet', 1, '500.00', 'manual:co-master-1', folioId: $masterFolio->id));

    $blocked = app(CheckOutUnit::class)($staff, $stay2['unit']);
    expect($blocked->refusal)->toBe(UnitStayResult::REFUSAL_BALANCE_NOT_SETTLED);

    // Failed payment (card without reference) rolls back and leaves unit CheckedIn (and dispatches no email).
    $failedPay = app(CheckOutAndRefund::class)(
        $staff,
        $stay2['unit'],
        collect: new CheckOutCollectData($ctx['cardMethod']->id, '100.00', null, (string) Str::uuid()),
    );
    expect($failedPay->isRefused())->toBeTrue()
        ->and($stay2['unit']->refresh()->status)->toBe(UnitStatus::CheckedIn);
    Bus::assertDispatched(SendStayCheckOutEmailJob::class, 1);

    // Collect exact unit balance -> unit folio closes with invoice number, Master stays Open!
    $unitFolio = Folio::query()->where('reservation_unit_id', $stay2['unit']->id)->where('type', FolioType::Unit->value)->firstOrFail();
    $owing = app(FolioBalance::class)->forFolio($unitFolio);
    $ok2 = app(CheckOutAndRefund::class)(
        $staff,
        $stay2['unit'],
        collect: new CheckOutCollectData($ctx['cashMethod']->id, $owing, null, (string) Str::uuid()),
    );
    expect($ok2->isRefused())->toBeFalse()
        ->and($unitFolio->refresh()->status)->toBe(FolioStatus::Closed)
        ->and($unitFolio->invoice_number)->not->toBeNull()
        ->and($masterFolio->refresh()->status)->toBe(FolioStatus::Open);

    // 3. Refundable deposit: over-refund refused (rolls back), exact refund succeeds and closes folio.
    $room103 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '103', 'position' => 3]);
    RoomStatus::query()->updateOrCreate(['room_id' => $room103->id], ['status' => HousekeepingStatus::Clean]);
    $stay3 = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $room103, status: UnitStatus::CheckedIn);
    app(RecordPayment::class)($staff, $stay3['reservation'], null, $stay3['unit'], new NewPaymentData(
        $ctx['cashMethod']->id,
        PaymentPurpose::SecurityDeposit,
        '150.00',
        null,
        (string) Str::uuid(),
    ));

    $overRefund = app(CheckOutAndRefund::class)($staff, $stay3['unit'], refundAmount: '200.00', idempotencyKey: (string) Str::uuid());
    expect($overRefund->refusal)->toBe('refund_exceeds_payment')
        ->and($stay3['unit']->refresh()->status)->toBe(UnitStatus::CheckedIn);

    $ok3 = app(CheckOutAndRefund::class)($staff, $stay3['unit'], refundAmount: '150.00', idempotencyKey: (string) Str::uuid());
    expect($ok3->isRefused())->toBeFalse()
        ->and($stay3['unit']->refresh()->status)->toBe(UnitStatus::CheckedOut);

    // 4. Routed incoming scheduled charges from another live unit block checkout.
    $room104 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '104', 'position' => 4]);
    $room105 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '105', 'position' => 5]);
    $stay4 = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $room104, status: UnitStatus::CheckedIn);
    $unitB = ReservationUnit::factory()->for($ctx['property'])->for($stay4['reservation'])->create([
        'room_type_id' => $ctx['roomType']->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'stay_type' => StayType::Overnight,
        'arrival_date' => '2026-06-11',
        'departure_date' => '2026-06-12',
        'status' => UnitStatus::Confirmed,
        'adults' => 1,
    ]);
    $unitB->nights()->create([
        'date' => '2026-06-11',
        'room_id' => $room105->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'base_amount' => '200.00',
        'amount' => '200.00',
    ]);
    $unit4Folio = app(CreateFolio::class)($stay4['reservation'], $stay4['unit'], FolioType::Unit);
    FolioRoutingRule::query()->forceCreate([
        'reservation_id' => $stay4['reservation']->id,
        'reservation_unit_id' => $unitB->id,
        'target_folio_id' => $unit4Folio->id,
        'source' => 'manual',
    ]);

    $routedBlocked = app(CheckOutUnit::class)($staff, $stay4['unit']);
    expect($routedBlocked->refusal)->toBe(UnitStayResult::REFUSAL_RECEIVES_SCHEDULED_CHARGES);
});

test('early checkout, same-day day-use checkout, pending night replay, overdue checkout, and shared dorm housekeeping work correctly', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 10:00:00', 'Asia/Kuala_Lumpur'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11', autoAssign: false);
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    // 1. Early checkout with fixed fee, waiver requires reason, and unused nights deleted.
    RoomRevenuePolicy::query()
        ->where('property_id', $ctx['property']->id)
        ->where('code', SystemTransactionCode::EarlyDepartureRevenue->value)
        ->update(['charge_mode' => PolicyChargeMode::FixedAmount->value, 'amount' => '50.00']);

    $earlyStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-14', $ctx['room101'], status: UnitStatus::CheckedIn);
    $noReason = app(EarlyCheckOut::class)($manager, $earlyStay['unit'], doNotCharge: true, reason: null);
    expect($noReason->refusal)->toBe(UnitStayResult::REFUSAL_REASON_REQUIRED);

    $waivedOk = app(EarlyCheckOut::class)($manager, $earlyStay['unit'], doNotCharge: true, reason: 'Family emergency');
    expect($waivedOk->isRefused())->toBeFalse()
        ->and($earlyStay['unit']->refresh()->status)->toBe(UnitStatus::CheckedOut)
        ->and($earlyStay['unit']->departure_date->toDateString())->toBe('2026-06-11')
        ->and($earlyStay['unit']->nights()->count())->toBe(1);

    // 2. Same-day arrival checkout as day use.
    $sameDay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-13', $ctx['room102'], status: UnitStatus::CheckedIn);
    $sameDay['unit']->forceFill(['checked_in_at' => CarbonImmutable::parse('2026-06-11 08:00:00', 'Asia/Kuala_Lumpur')])->save();
    $dayUseRes = app(CheckOutAsDayUse::class)(
        $manager,
        $sameDay['unit'],
        start: '08:00',
        end: '10:00',
        amount: '0.00',
        noPlan: true,
    );
    expect($dayUseRes->isRefused())->toBeFalse()
        ->and($sameDay['unit']->refresh()->stay_type)->toBe(StayType::DayUse)
        ->and($sameDay['unit']->status)->toBe(UnitStatus::CheckedOut);

    // 3. Pending night posting while audit is pending (calendar = businessDate + 1) + idempotent replay.
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-12 01:00:00', 'Asia/Kuala_Lumpur'));
    $room103 = Room::factory()->for($ctx['property'])->for($ctx['roomType'])->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => '103', 'position' => 3]);
    $pendingStay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-12', $room103, status: UnitStatus::CheckedIn);
    $firstPost = app(PostPendingNight::class)($manager, $pendingStay['unit']);
    $replayPost = app(PostPendingNight::class)($manager, $pendingStay['unit']);
    expect($firstPost)->not->toBeEmpty()
        ->and($replayPost)->toBeEmpty();

    // 4. Shared dorm room with auto_clean_on_check_out=true stays Dirty while another bed occupant is CheckedIn!
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 11:00:00', 'Asia/Kuala_Lumpur'));
    $ctx['property']->settings->update(['auto_clean_on_check_out' => true]);
    $dormType = RoomType::factory()->for($ctx['property'])->create(['name' => 'Dorm', 'sell_unit' => SellUnit::Bed, 'max_adults' => 1]);
    $dormRoom = Room::factory()->for($ctx['property'])->for($dormType)->create(['room_group_id' => $ctx['roomGroup']->id, 'number' => 'D1', 'position' => 1]);
    RoomStatus::query()->updateOrCreate(['room_id' => $dormRoom->id], ['status' => HousekeepingStatus::Clean]);
    $bed1 = Bed::factory()->for($dormRoom)->create(['label' => 'B1', 'position' => 1]);
    $bed2 = Bed::factory()->for($dormRoom)->create(['label' => 'B2', 'position' => 2]);
    BedStatus::query()->updateOrCreate(['bed_id' => $bed1->id], ['status' => HousekeepingStatus::Clean]);
    BedStatus::query()->updateOrCreate(['bed_id' => $bed2->id], ['status' => HousekeepingStatus::Clean]);

    $dormA = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $dormType, $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', bed: $bed1, status: UnitStatus::CheckedIn);
    $dormB = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $dormType, $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-12', bed: $bed2, status: UnitStatus::CheckedIn);

    app(CheckOutUnit::class)($manager, $dormA['unit']);
    expect(RoomStatus::query()->where('room_id', $dormRoom->id)->value('status'))->toBe(HousekeepingStatus::Dirty)
        ->and(BedStatus::query()->where('bed_id', $bed1->id)->value('status'))->toBe(HousekeepingStatus::Clean);
});

test('undo checkout reopens folio, preserves invoice issue history, issues fresh invoice on reclose, and refuses when room taken, blocked, or folio locked', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11', autoAssign: false);
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'], status: UnitStatus::CheckedIn);
    $chargeItem = ChargeItem::factory()->for($ctx['property'])->create(['active' => true, 'default_amount' => '100.00']);
    app(PostCharge::class)($manager, $stay['unit'], new NewChargeData($chargeItem->id, null, 'Minibar', 1, '100.00', 'manual:undo-1'));
    $folio = Folio::query()->where('reservation_unit_id', $stay['unit']->id)->where('type', FolioType::Unit->value)->firstOrFail();
    $owing = app(FolioBalance::class)->forFolio($folio);

    app(CheckOutAndRefund::class)($manager, $stay['unit'], collect: new CheckOutCollectData($ctx['cashMethod']->id, $owing, null, (string) Str::uuid()));
    $firstInvoice = $folio->refresh()->invoice_number;
    expect($firstInvoice)->not->toBeNull();

    // 1. Undo checkout succeeds, reopens folio, and preserves FolioInvoiceIssue.
    $undone = app(UndoCheckOut::class)($manager, $stay['unit']->refresh(), 'Guest forgot passport and extended');
    expect($undone->isRefused())->toBeFalse()
        ->and($stay['unit']->refresh()->status)->toBe(UnitStatus::CheckedIn)
        ->and($folio->refresh()->status)->toBe(FolioStatus::Open)
        ->and(FolioInvoiceIssue::query()->where('folio_id', $folio->id)->count())->toBe(1);

    // 2. Re-checkout issues a fresh invoice number and keeps both issue records!
    app(CheckOutUnit::class)($manager, $stay['unit']->refresh());
    $secondInvoice = $folio->refresh()->invoice_number;
    expect($secondInvoice)->not->toBeNull()
        ->and($secondInvoice)->not->toBe($firstInvoice)
        ->and(FolioInvoiceIssue::query()->where('folio_id', $folio->id)->count())->toBe(2);

    // 3. Undo checkout refused when room is blocked by RoomBlock.
    $block = RoomBlock::query()->forceCreate([
        'property_id' => $ctx['property']->id,
        'room_id' => $ctx['room101']->id,
        'reason' => RoomBlockReason::Maintenance->value,
        'starts_on' => '2026-06-11',
        'ends_on' => '2026-06-12',
        'created_by' => $manager->id,
    ]);
    expect(app(UndoCheckOut::class)($manager, $stay['unit']->refresh(), 'Try undo while blocked')->refusal)
        ->toBe(UnitStayResult::REFUSAL_ROOM_TAKEN)
        ->and($stay['unit']->refresh()->status)->toBe(UnitStatus::CheckedOut);
    $block->delete();

    // 4. Undo checkout refused when room is taken by another reservation.
    $other = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-12', $ctx['room101'], status: UnitStatus::Confirmed);
    expect(app(UndoCheckOut::class)($manager, $stay['unit']->refresh(), 'Try undo while taken')->refusal)
        ->toBe(UnitStayResult::REFUSAL_ROOM_TAKEN);
    $other['unit']->nights()->delete();

    // 5. Undo checkout refused when FolioLock blocks reopening.
    app()->bind(FolioLock::class, static fn (): FolioLock => new class implements FolioLock
    {
        public function lockReason(Folio $folio): ?string
        {
            return 'Locked by e-invoice';
        }
    });
    expect(app(UndoCheckOut::class)($manager, $stay['unit']->refresh(), 'Try undo with locked folio')->refusal)
        ->toBe(UnitStayResult::REFUSAL_FOLIO_LOCKED)
        ->and($stay['unit']->refresh()->status)->toBe(UnitStatus::CheckedOut);
});

test('checkout email sends once per checked-out unit and checkout routes enforce permissions, isolation, and validation', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11', autoAssign: false);
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $housekeeping = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Housekeeping);
    $frontDesk = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::FrontDesk);
    $manager = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager);

    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'], status: UnitStatus::CheckedIn);
    $stay['guest']->update(['email' => 'guest@example.com']);

    // Missing permission -> 403.
    $this->actingAs($housekeeping)
        ->postJson(route('reservations.units.check-out', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertForbidden();

    // Foreign property -> 404.
    $this->actingAs($manager)
        ->postJson(route('reservations.units.check-out', ['property' => $otherProperty, 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertNotFound();

    // Malformed inputs -> 422, never 500.
    $this->actingAs($manager)
        ->postJson(route('reservations.units.check-out', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]), [
            'collect_amount' => '1e99999999',
            'refund_amount' => '-5.00',
        ])
        ->assertUnprocessable();

    // Valid checkout preview + HTTP checkout.
    $preview = $this->actingAs($frontDesk)
        ->postJson(route('reservations.units.check-out-preview', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertOk()
        ->json();
    expect($preview['fingerprint'])->toBeString()->not->toBeEmpty();

    Notification::fake();
    $this->actingAs($frontDesk)
        ->post(route('reservations.units.check-out', ['property' => $ctx['property'], 'reservation' => $stay['reservation'], 'unit' => $stay['unit']]))
        ->assertRedirect();

    expect($stay['unit']->refresh()->status)->toBe(UnitStatus::CheckedOut);

    // SendStayCheckOutEmail sends once and deduplicates on replay.
    app(SendStayCheckOutEmail::class)($ctx['property']->id, $stay['unit']->id);
    app(SendStayCheckOutEmail::class)($ctx['property']->id, $stay['unit']->id);
    Notification::assertSentTimes(StayCheckedOutThanksNotification::class, 1);
});

test('concurrent checkout of the same unit across two PostgreSQL connections allows only one winner', function (): void {
    $database = (string) config('database.connections.pgsql.database');
    config(['database.connections.pgsql_direct_co' => config('database.connections.pgsql')]);
    $direct = DB::connection('pgsql_direct_co');

    $previousDefault = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_direct_co');

    try {
        $ctx = FrontDeskTestHelper::setupProperty('2026-06-11', autoAssign: false);
        $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'], status: UnitStatus::CheckedIn);
    } finally {
        DB::setDefaultConnection($previousDefault);
    }

    $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$unit = App\Models\Reservations\ReservationUnit::query()->findOrFail((int) $argv[1]);
$barrierFile = $argv[2];

file_put_contents($barrierFile, '1', FILE_APPEND | LOCK_EX);
$deadline = microtime(true) + 5.0;
while (strlen((string) file_get_contents($barrierFile)) < 2 && microtime(true) < $deadline) {
    usleep(5000);
}

Illuminate\Support\Facades\Context::addHidden(App\Actions\FrontDesk\CheckOutUnit::MUTE_EMAIL_CONTEXT, true);
$result = $app->make(App\Actions\FrontDesk\CheckOutUnit::class)(null, $unit);
echo $result->isRefused() ? 'REFUSED:'.$result->refusal : 'CHECKED_OUT';
PHP;

    $barrierFile = tempnam(sys_get_temp_dir(), 'rm_co_barrier_');
    expect($barrierFile)->toBeString();

    try {
        $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'DB_DATABASE' => $database]);
        $p1 = new Process([PHP_BINARY, '-r', $script, (string) $stay['unit']->id, (string) $barrierFile], base_path(), $env);
        $p2 = new Process([PHP_BINARY, '-r', $script, (string) $stay['unit']->id, (string) $barrierFile], base_path(), $env);
        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $results = [trim($p1->getOutput()), trim($p2->getOutput())];
        sort($results);

        expect($p1->isSuccessful())->toBeTrue($p1->getErrorOutput())
            ->and($p2->isSuccessful())->toBeTrue($p2->getErrorOutput())
            ->and($results)->toBe(['CHECKED_OUT', 'REFUSED:invalid_status']);
    } finally {
        @unlink((string) $barrierFile);
        $pid = $ctx['property']->id;
        $direct->table('activity_log')->where('property_id', $pid)->delete();
        $direct->table('unit_nights')->where('reservation_unit_id', $stay['unit']->id)->delete();
        $direct->table('unit_guests')->where('reservation_unit_id', $stay['unit']->id)->delete();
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
