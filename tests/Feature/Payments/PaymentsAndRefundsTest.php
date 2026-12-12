<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundFolioCredit;
use App\Actions\Payments\RefundPayment;
use App\Actions\Payments\VoidPayment;
use App\Actions\Staff\SeedDefaultRoles;
use App\Data\Payments\NewPaymentData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\BusinessDates\DocumentType;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\RoutingRuleSource;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\BusinessDates\DocumentSequence;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Guests\Guest;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Folio\FolioBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

function payStaff(Property $property, array $permissions): User
{
    app(SeedDefaultRoles::class)($property);
    $user = User::factory()->create();
    PropertyMembership::factory()->create(['property_id' => $property->id, 'user_id' => $user->id]);
    setPermissionsTeamId($property->id);
    $role = Role::create(['property_id' => $property->id, 'name' => 'role-'.Str::random(6), 'guard_name' => 'web']);
    $role->syncPermissions(array_map(static fn (PermissionEnum $p): string => $p->value, $permissions));
    $user->assignRole($role);

    return $user;
}

function paySetup(string $businessDate = '2026-12-12'): array
{
    $property = Property::factory()->create(['country_code' => 'MY']);
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    BusinessDate::factory()->create(['property_id' => $property->id, 'date' => $businessDate, 'status' => BusinessDateStatus::Open]);

    $roomCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'ROOM', 'name' => 'Room Revenue',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::Room,
        'system_key' => SystemTransactionCode::RoomRevenue->value, 'is_system' => true, 'active' => true,
    ]);
    $feeCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'FEE', 'name' => 'Card Surcharge',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::Fee,
        'system_key' => SystemTransactionCode::FeeRevenue->value, 'is_system' => true, 'active' => true,
    ]);
    $sstCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'SST', 'name' => 'Service Tax 8%',
        'kind' => TransactionKind::Tax, 'category' => TransactionCategory::Tax,
        'system_key' => SystemTransactionCode::SstTax->value, 'is_system' => true, 'active' => true,
    ]);
    $sst = Tax::factory()->create([
        'property_id' => $property->id, 'code' => 'SST', 'name' => 'Service Tax 8%',
        'rate_type' => TaxRateType::Percent, 'rate' => '8.0000', 'is_inclusive' => false,
        'foreign_guests_only' => false, 'collect_at_check_in' => false, 'enabled' => true,
        'transaction_code_id' => $sstCode->id,
    ]);
    $sst->applicableTransactionCodes()->attach($feeCode->id);

    $surchargeItem = ChargeItem::factory()->create([
        'property_id' => $property->id, 'transaction_code_id' => $feeCode->id,
        'name' => 'Card Processing Fee', 'default_amount' => null, 'allow_override' => true, 'active' => true,
    ]);

    $cashCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'CASH', 'name' => 'Cash',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Cash,
        'system_key' => SystemTransactionCode::CashPayment->value, 'is_system' => true, 'active' => true,
    ]);
    $cardCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'CARD', 'name' => 'Card',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Card,
        'system_key' => SystemTransactionCode::CardPayment->value, 'is_system' => true, 'active' => true,
    ]);
    $bankCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'BANK', 'name' => 'Bank Transfer',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::BankTransfer,
        'system_key' => SystemTransactionCode::BankTransferPayment->value, 'is_system' => true, 'active' => true,
    ]);
    $refundCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'REFUND', 'name' => 'Refund',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Refund,
        'system_key' => SystemTransactionCode::Refund->value, 'is_system' => true, 'active' => true,
    ]);

    $cashMethod = PaymentMethod::factory()->create([
        'property_id' => $property->id, 'name' => 'Cash', 'type' => PaymentMethodType::Cash,
        'transaction_code_id' => $cashCode->id, 'requires_reference' => false, 'active' => true,
    ]);
    $cardMethod = PaymentMethod::factory()->create([
        'property_id' => $property->id, 'name' => 'Visa / Mastercard', 'type' => PaymentMethodType::Card,
        'transaction_code_id' => $cardCode->id, 'requires_reference' => true, 'active' => true,
        'surcharge_type' => SurchargeType::Percent, 'surcharge_value' => '2.50',
        'surcharge_charge_item_id' => $surchargeItem->id,
    ]);
    $bankMethod = PaymentMethod::factory()->create([
        'property_id' => $property->id, 'name' => 'Bank Transfer', 'type' => PaymentMethodType::BankTransfer,
        'transaction_code_id' => $bankCode->id, 'requires_reference' => true, 'active' => true,
    ]);

    $guest = Guest::factory()->create(['property_id' => $property->id, 'nationality_code' => 'MY']);
    $reservation = Reservation::factory()->create([
        'property_id' => $property->id, 'booker_guest_id' => $guest->id, 'created_at' => $businessDate.' 09:00:00',
    ]);
    $unit = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $property->id, 'reservation_id' => $reservation->id,
        'arrival_date' => $businessDate, 'departure_date' => '2026-12-15',
    ]);

    return compact('property', 'roomCode', 'feeCode', 'sstCode', 'sst', 'surchargeItem', 'cashMethod', 'cardMethod', 'bankMethod', 'refundCode', 'guest', 'reservation', 'unit');
}

test('surcharge, surcharge tax, payment line, receipt allocation, replay, and net balance effects are exact', function (): void {
    $ctx = paySetup();
    $owner = payStaff($ctx['property'], PermissionEnum::cases());

    // Quote card payment of 200.00 -> 2.5% surcharge = 5.00, 8% SST = 0.40, total = 205.40.
    $this->actingAs($owner)
        ->postJson(route('reservations.payments.quote', [$ctx['property'], $ctx['reservation']]), [
            'payment_method_id' => $ctx['cardMethod']->id,
            'amount' => '200.00',
        ])
        ->assertOk()
        ->assertJsonPath('quote.amount', '200.00')
        ->assertJsonPath('quote.surcharge', '5.00')
        ->assertJsonPath('quote.surcharge_tax', '0.40')
        ->assertJsonPath('quote.total', '205.40');

    $this->postJson(route('reservations.payments.quote', [$ctx['property'], $ctx['reservation']]), [
        'payment_method_id' => $ctx['cardMethod']->id,
        'amount' => '9999999999.99',
    ])->assertUnprocessable()->assertJsonPath('refusal', PaymentResult::REFUSAL_AMOUNT_INVALID);

    // Recording on a unit with no folio creates the unit folio atomically!
    $record = app(RecordPayment::class);
    $res = $record($owner, $ctx['reservation'], null, $ctx['unit'], new NewPaymentData(
        paymentMethodId: $ctx['cardMethod']->id,
        purpose: PaymentPurpose::Settlement,
        amount: '200.00',
        reference: 'AUTH-991',
        idempotencyKey: 'pay-card-1',
    ));

    expect($res->isRefused())->toBeFalse()
        ->and($res->replayed)->toBeFalse()
        ->and($res->payment)->not->toBeNull()
        ->and($res->payment->amount)->toBe('205.40')
        ->and($res->payment->receipt_number)->not->toBeNull()
        ->and($res->payment->surcharge_line_id)->not->toBeNull();

    $folio = $res->payment->folio;
    // Net balance effect: +5.00 surcharge + 0.40 tax - 205.40 payment = -200.00!
    expect(app(FolioBalance::class)->forFolio($folio))->toBe('-200.00');

    // All three lines share one posting_group UUID.
    $groups = FolioLine::query()->where('folio_id', $folio->id)->pluck('posting_group')->unique();
    expect($groups)->toHaveCount(1);

    // Same-key replay within same reservation returns original payment without new rows or receipt numbers.
    $replay = $record($owner, $ctx['reservation'], $folio, null, new NewPaymentData(
        paymentMethodId: $ctx['cardMethod']->id,
        purpose: PaymentPurpose::Settlement,
        amount: '200.00',
        reference: 'AUTH-991',
        idempotencyKey: 'pay-card-1',
    ));
    expect($replay->replayed)->toBeTrue()
        ->and($replay->payment?->id)->toBe($res->payment->id);

    $master = app(CreateFolio::class)($ctx['reservation'], null);
    $wrongFolio = $record($owner, $ctx['reservation'], $master, null, new NewPaymentData(
        paymentMethodId: $ctx['cardMethod']->id,
        purpose: PaymentPurpose::Settlement,
        amount: '200.00',
        reference: 'AUTH-991',
        idempotencyKey: 'pay-card-1',
    ));
    expect($wrongFolio->refusal)->toBe(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND)
        ->and($wrongFolio->payment)->toBeNull();

    // Same key on ANOTHER reservation in the same property is REFUSED (ownership scope!).
    $otherRes = Reservation::factory()->create(['property_id' => $ctx['property']->id, 'booker_guest_id' => $ctx['guest']->id]);
    $otherFolio = app(CreateFolio::class)($otherRes, null);
    $crossReplay = $record($owner, $otherRes, $otherFolio, null, new NewPaymentData(
        paymentMethodId: $ctx['cardMethod']->id,
        purpose: PaymentPurpose::Settlement,
        amount: '200.00',
        reference: 'AUTH-991',
        idempotencyKey: 'pay-card-1',
    ));
    expect($crossReplay->isRefused())->toBeTrue()
        ->and($crossReplay->refusal)->toBe(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);

    // Refunding 200.00 leaves surcharge (5.40) intact on folio (surcharge is NOT refunded automatically).
    $refundRes = app(RefundPayment::class)($owner, $res->payment, '200.00', 'REF-1', 'ref-card-1');
    expect($refundRes->isRefused())->toBeFalse()
        ->and($refundRes->payment->receipt_number)->toBeNull();
    expect(app(FolioBalance::class)->forFolio($folio))->toBe('0.00');
});

test('deposit and advance routing, wrong-property methods, and rollback after refusal', function (): void {
    $ctx = paySetup();
    $owner = payStaff($ctx['property'], PermissionEnum::cases());
    $master = app(CreateFolio::class)($ctx['reservation'], null);
    FolioRoutingRule::factory()->create([
        'reservation_id' => $ctx['reservation']->id,
        'target_folio_id' => $master->id,
        'category' => TransactionCategory::Room,
        'source' => RoutingRuleSource::BillingMode,
    ]);

    $record = app(RecordPayment::class);

    // Security deposit on Master is refused (deposit_on_unit_only).
    $depMaster = $record($owner, $ctx['reservation'], $master, null, new NewPaymentData(
        paymentMethodId: $ctx['cashMethod']->id, purpose: PaymentPurpose::SecurityDeposit,
        amount: '100.00', reference: null, idempotencyKey: 'dep-master-1',
    ));
    expect($depMaster->refusal)->toBe(PaymentResult::REFUSAL_DEPOSIT_ON_UNIT_ONLY);

    // Advance on unit when room charges route to Master is refused (advance_on_master), and no folio or receipt is created!
    $advUnit = $record($owner, $ctx['reservation'], null, $ctx['unit'], new NewPaymentData(
        paymentMethodId: $ctx['cashMethod']->id, purpose: PaymentPurpose::Advance,
        amount: '100.00', reference: null, idempotencyKey: 'adv-unit-1',
    ));
    expect($advUnit->refusal)->toBe(PaymentResult::REFUSAL_ADVANCE_ON_MASTER)
        ->and(Folio::query()->where('reservation_unit_id', $ctx['unit']->id)->exists())->toBeFalse()
        ->and(DocumentSequence::query()->where('property_id', $ctx['property']->id)->where('type', DocumentType::Receipt->value)->exists())->toBeFalse();

    // Advance on Master succeeds.
    $advMaster = $record($owner, $ctx['reservation'], $master, null, new NewPaymentData(
        paymentMethodId: $ctx['cashMethod']->id, purpose: PaymentPurpose::Advance,
        amount: '100.00', reference: null, idempotencyKey: 'adv-master-1',
    ));
    expect($advMaster->isRefused())->toBeFalse();

    // Wrong-property payment method is refused.
    $otherProp = Property::factory()->create();
    $otherCode = TransactionCode::factory()->create([
        'property_id' => $otherProp->id, 'code' => 'CASH', 'name' => 'Cash',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Cash, 'active' => true,
    ]);
    $otherMethod = PaymentMethod::factory()->create([
        'property_id' => $otherProp->id, 'name' => 'Other Cash', 'type' => PaymentMethodType::Cash,
        'transaction_code_id' => $otherCode->id, 'active' => true,
    ]);

    $wrongMethod = $record($owner, $ctx['reservation'], $master, null, new NewPaymentData(
        paymentMethodId: $otherMethod->id, purpose: PaymentPurpose::Settlement,
        amount: '50.00', reference: null, idempotencyKey: 'wrong-method-1',
    ));
    expect($wrongMethod->refusal)->toBe(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
});

test('void rules, other-method permission and reason, cash restriction, and folio credit refund', function (): void {
    $ctx = paySetup();
    $frontDesk = payStaff($ctx['property'], [PermissionEnum::PaymentRecord, PermissionEnum::PaymentRefund]);
    $manager = payStaff($ctx['property'], [PermissionEnum::PaymentRecord, PermissionEnum::PaymentRefund, PermissionEnum::PaymentRefundOtherMethod]);

    $record = app(RecordPayment::class);
    $refund = app(RefundPayment::class);
    $void = app(VoidPayment::class);

    $p1 = $record($frontDesk, $ctx['reservation'], null, $ctx['unit'], new NewPaymentData(
        paymentMethodId: $ctx['bankMethod']->id, purpose: PaymentPurpose::Settlement,
        amount: '100.00', reference: 'TXN-1', idempotencyKey: 'pay-bank-1',
    ))->payment;
    expect($p1)->not->toBeNull();

    // Non-cash payment cannot be refunded to Cash even by a Manager.
    $toCash = $refund($manager, $p1, '50.00', null, 'ref-cash-1', methodId: $ctx['cashMethod']->id, reason: 'Guest asked');
    expect($toCash->refusal)->toBe(PaymentResult::REFUSAL_REFUND_METHOD_MISMATCH);

    // Front desk without payment.refund-other-method cannot refund to another method.
    $noPermOther = $refund($frontDesk, $p1, '50.00', null, 'ref-other-1', methodId: $ctx['cardMethod']->id, reason: 'Card');
    expect($noPermOther->refusal)->toBe(PaymentResult::REFUSAL_OTHER_METHOD_NOT_ALLOWED);

    // Manager without reason is refused.
    $noReason = $refund($manager, $p1, '50.00', null, 'ref-other-2', methodId: $ctx['cardMethod']->id, reason: null);
    expect($noReason->refusal)->toBe(PaymentResult::REFUSAL_REASON_REQUIRED);

    // Manager with reason succeeds to another non-cash method.
    $okOther = $refund($manager, $p1, '30.00', null, 'ref-other-3', methodId: $ctx['cardMethod']->id, reason: 'Refunded to card');
    expect($okOther->isRefused())->toBeFalse();

    // Void after partial refund is refused (void_has_refund).
    $voidAfterPartial = $void($manager, $p1, 'void-1');
    expect($voidAfterPartial->refusal)->toBe(PaymentResult::REFUSAL_VOID_HAS_REFUND);

    // Same-day void on a fresh payment succeeds.
    $p2 = $record($frontDesk, $ctx['reservation'], $p1->folio, null, new NewPaymentData(
        paymentMethodId: $ctx['cashMethod']->id, purpose: PaymentPurpose::SecurityDeposit,
        amount: '50.00', reference: null, idempotencyKey: 'pay-dep-1',
    ))->payment;
    $voidOk = $void($frontDesk, $p2, 'void-2', 'Keyed wrong amount');
    expect($voidOk->isRefused())->toBeFalse()
        ->and($voidOk->payment->voided)->toBeTrue();

    // Next-day void is refused (void_not_same_day).
    $p3 = $record($frontDesk, $ctx['reservation'], $p1->folio, null, new NewPaymentData(
        paymentMethodId: $ctx['cashMethod']->id, purpose: PaymentPurpose::Settlement,
        amount: '40.00', reference: null, idempotencyKey: 'pay-nextday-1',
    ))->payment;
    BusinessDate::query()->where('property_id', $ctx['property']->id)->update(['status' => BusinessDateStatus::Closed]);
    BusinessDate::factory()->create(['property_id' => $ctx['property']->id, 'date' => '2026-12-13', 'status' => BusinessDateStatus::Open]);

    expect($void($frontDesk, $p3, 'void-3')->refusal)->toBe(PaymentResult::REFUSAL_VOID_NOT_SAME_DAY);

    // Folio credit refund refunds remaining credit (70 + 40 = 110) newest first.
    $creditRes = app(RefundFolioCredit::class)($manager, $p1->folio, '110.00', null, null, 'credit-1');
    expect($creditRes->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($p1->folio))->toBe('0.00');
});

test('two independent PostgreSQL connections competing to refund the same payment never exceed its amount', function (): void {
    $database = (string) config('database.connections.pgsql.database');
    config(['database.connections.pgsql_direct' => config('database.connections.pgsql')]);
    $direct = DB::connection('pgsql_direct');

    $previousDefault = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_direct');

    try {
        $ctx = paySetup('2026-12-12');
        $payment = app(RecordPayment::class)(null, $ctx['reservation'], null, $ctx['unit'], new NewPaymentData(
            paymentMethodId: $ctx['cashMethod']->id,
            purpose: PaymentPurpose::Settlement,
            amount: '100.00',
            reference: null,
            idempotencyKey: 'race-pay-1',
        ))->payment;
        expect($payment)->not->toBeNull();
    } finally {
        DB::setDefaultConnection($previousDefault);
    }

    $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$payment = App\Models\Payments\Payment::query()->findOrFail((int) $argv[1]);
$key = $argv[2];
$barrierFile = $argv[3];

file_put_contents($barrierFile, '1', FILE_APPEND | LOCK_EX);
$deadline = microtime(true) + 5.0;
while (strlen((string) file_get_contents($barrierFile)) < 2 && microtime(true) < $deadline) {
    usleep(5000);
}

$result = $app->make(App\Actions\Payments\RefundPayment::class)(null, $payment, '80.00', null, $key);
echo $result->isRefused() ? 'REFUSED:'.$result->refusal : 'REFUNDED';
PHP;

    $barrierFile = tempnam(sys_get_temp_dir(), 'rm_refund_barrier_');
    expect($barrierFile)->toBeString();

    try {
        $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'DB_DATABASE' => $database]);
        $p1 = new Process([PHP_BINARY, '-r', $script, (string) $payment->id, 'race-ref-1', (string) $barrierFile], base_path(), $env);
        $p2 = new Process([PHP_BINARY, '-r', $script, (string) $payment->id, 'race-ref-2', (string) $barrierFile], base_path(), $env);
        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $results = [trim($p1->getOutput()), trim($p2->getOutput())];
        sort($results);

        expect($p1->isSuccessful())->toBeTrue($p1->getErrorOutput())
            ->and($p2->isSuccessful())->toBeTrue($p2->getErrorOutput())
            ->and($results)->toBe(['REFUNDED', 'REFUSED:refund_exceeds_payment'])
            ->and((string) $direct->table('payments')->where('refund_of_id', $payment->id)->sum('amount'))->toBe('80.00');
    } finally {
        @unlink((string) $barrierFile);
        $direct->statement('ALTER TABLE payments DISABLE TRIGGER payments_immutable');
        $direct->table('payments')->where('property_id', $ctx['property']->id)->delete();
        $direct->statement('ALTER TABLE payments ENABLE TRIGGER payments_immutable');
        $direct->statement('ALTER TABLE folio_lines DISABLE TRIGGER folio_lines_immutable');
        $direct->table('folio_lines')->where('property_id', $ctx['property']->id)->delete();
        $direct->statement('ALTER TABLE folio_lines ENABLE TRIGGER folio_lines_immutable');
        $direct->table('folios')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('activity_log')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('document_sequences')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('property_document_prefix_histories')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('reservation_units')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('reservations')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('booking_sources')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('guests')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('payment_methods')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('charge_items')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('tax_transaction_code')->where('tax_id', $ctx['sst']->id)->delete();
        $direct->table('taxes')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('transaction_codes')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('rate_plans')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('room_types')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('business_dates')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('property_settings')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('property_licences')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('properties')->where('id', $ctx['property']->id)->delete();
        DB::purge('pgsql_direct');
    }
});
