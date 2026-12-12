<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostFolioCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\Folio\ReverseLine;
use App\Data\Folio\NewChargeData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\RoutingRuleSource;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Guests\Guest;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\CollectedTaxPayer;
use App\Services\Folio\FolioBalance;
use App\Services\Folio\FolioRouter;
use Brick\Money\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * @return array{property: Property, reservation: Reservation, unit: ReservationUnit, roomCode: TransactionCode, fnbCode: TransactionCode, fnbItem: ChargeItem}
 */
function ledgerSetup(string $businessDate = '2026-12-12', string $guestNationality = 'MY'): array
{
    $property = Property::factory()->create(['country_code' => 'MY']);
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);

    BusinessDate::factory()->create([
        'property_id' => $property->id,
        'date' => $businessDate,
        'status' => BusinessDateStatus::Open,
    ]);

    $guest = Guest::factory()->create([
        'property_id' => $property->id,
        'nationality_code' => $guestNationality,
    ]);

    $reservation = Reservation::factory()->create([
        'property_id' => $property->id,
        'booker_guest_id' => $guest->id,
        'created_at' => $businessDate.' 09:00:00',
    ]);

    $unit = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'arrival_date' => $businessDate,
        'departure_date' => '2026-12-15',
    ]);

    $roomCode = TransactionCode::factory()->create([
        'property_id' => $property->id,
        'code' => 'ROOM',
        'name' => 'Room Revenue',
        'kind' => TransactionKind::Charge,
        'category' => TransactionCategory::Room,
        'active' => true,
    ]);

    $fnbCode = TransactionCode::factory()->create([
        'property_id' => $property->id,
        'code' => 'FNB',
        'name' => 'Food and Beverage',
        'kind' => TransactionKind::Charge,
        'category' => TransactionCategory::FoodAndBeverage,
        'active' => true,
    ]);

    $fnbItem = ChargeItem::factory()->create([
        'property_id' => $property->id,
        'transaction_code_id' => $fnbCode->id,
        'name' => 'Club Sandwich',
        'default_amount' => '35.50',
        'allow_override' => true,
        'active' => true,
    ]);

    return compact('property', 'reservation', 'unit', 'roomCode', 'fnbCode', 'fnbItem');
}

test('posting charges with inclusive and exclusive taxes balances to the sen and reverses cleanly (F1, F7)', function (): void {
    $ctx = ledgerSetup('2026-12-12', 'US');

    $sstCode = TransactionCode::factory()->create([
        'property_id' => $ctx['property']->id,
        'code' => 'SST',
        'kind' => TransactionKind::Tax,
        'category' => TransactionCategory::Tax,
    ]);
    $ttxCode = TransactionCode::factory()->create([
        'property_id' => $ctx['property']->id,
        'code' => 'TTX',
        'kind' => TransactionKind::Tax,
        'category' => TransactionCategory::Tax,
    ]);

    $sst = Tax::factory()->create([
        'property_id' => $ctx['property']->id,
        'transaction_code_id' => $sstCode->id,
        'name' => 'SST 8%',
        'rate_type' => TaxRateType::Percent,
        'rate' => '8.00',
        'is_inclusive' => true,
        'foreign_guests_only' => false,
        'enabled' => true,
    ]);
    $ttx = Tax::factory()->create([
        'property_id' => $ctx['property']->id,
        'transaction_code_id' => $ttxCode->id,
        'name' => 'Tourism Tax',
        'rate_type' => TaxRateType::Flat,
        'rate' => '10.00',
        'is_inclusive' => false,
        'foreign_guests_only' => true,
        'enabled' => true,
    ]);
    $sst->applicableTransactionCodes()->attach($ctx['fnbCode']->id);
    $ttx->applicableTransactionCodes()->attach($ctx['fnbCode']->id);

    $postCharge = app(PostCharge::class);
    $balance = app(FolioBalance::class);
    $reverseLine = app(ReverseLine::class);

    $result = $postCharge(null, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 2,
        unitAmount: '54.00',
        idempotencyKey: 'manual:test-key-1',
    ));

    // Entered gross = 108.00 (8% inclusive -> net 100.00 + SST 8.00) + exclusive flat 10.00 * 2 = 20.00 -> total 128.00.
    expect($result->isRefused())->toBeFalse()
        ->and($result->replayed)->toBeFalse()
        ->and($result->lines)->toHaveCount(3)
        ->and($result->lines[0]->amount)->toBe('100.00')
        ->and($result->lines[0]->unit_amount)->toBe('54.00')
        ->and($result->lines[1]->amount)->toBe('8.00')
        ->and($result->lines[2]->amount)->toBe('20.00')
        ->and($result->lines[0]->posting_group)->toBe($result->lines[1]->posting_group)
        ->and($result->lines[0]->posting_group)->toBe($result->lines[2]->posting_group);

    $folio = $result->lines[0]->folio;
    expect($balance->forFolio($folio))->toBe('128.00')
        ->and($balance->forReservations($ctx['property']->id, [$ctx['reservation']->id])[$ctx['reservation']->id])->toBe('128.00');

    // Replaying the same idempotency key writes nothing and returns the existing lines.
    $replay = $postCharge(null, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 2,
        unitAmount: '54.00',
        idempotencyKey: 'manual:test-key-1',
    ));
    expect($replay->replayed)->toBeTrue()
        ->and($replay->lines[0]->id)->toBe($result->lines[0]->id)
        ->and($balance->forFolio($folio))->toBe('128.00');

    // Reversing cancels the charge and both tax children exactly to 0.00.
    $reversal = $reverseLine(null, $result->lines[0]);
    expect($reversal->isRefused())->toBeFalse()
        ->and($reversal->lines)->toHaveCount(3)
        ->and($balance->forFolio($folio))->toBe('0.00');

    // Reversing a second time, reversing a child, or reversing a reversal are all refused.
    expect($reverseLine(null, $result->lines[0])->refusal)->toBe(PostingResult::REFUSAL_ALREADY_REVERSED)
        ->and($reverseLine(null, $result->lines[1])->refusal)->toBe(PostingResult::REFUSAL_LINE_IS_CHILD)
        ->and($reverseLine(null, $reversal->lines[0])->refusal)->toBe(PostingResult::REFUSAL_LINE_IS_REVERSAL);
});

test('same idempotency key succeeds across different properties and is refused across reservations in the same property', function (): void {
    $ctxA = ledgerSetup('2026-12-12');
    $ctxB = ledgerSetup('2026-12-12');
    $postCharge = app(PostCharge::class);

    $first = $postCharge(null, $ctxA['unit'], new NewChargeData(
        chargeItemId: $ctxA['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 1,
        unitAmount: '35.50',
        idempotencyKey: 'manual:shared-across-properties',
    ));
    $otherProperty = $postCharge(null, $ctxB['unit'], new NewChargeData(
        chargeItemId: $ctxB['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 1,
        unitAmount: '35.50',
        idempotencyKey: 'manual:shared-across-properties',
    ));

    expect($first->isRefused())->toBeFalse()
        ->and($otherProperty->isRefused())->toBeFalse()
        ->and($otherProperty->replayed)->toBeFalse()
        ->and($otherProperty->lines[0]->id)->not->toBe($first->lines[0]->id);

    // Another reservation in Property A reusing the same key is refused and never leaks lines.
    $otherResA = Reservation::factory()->create(['property_id' => $ctxA['property']->id]);
    $otherUnitA = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $ctxA['property']->id,
        'reservation_id' => $otherResA->id,
    ]);
    $outsider = User::factory()->create();
    $unauthorizedReplay = $postCharge($outsider, $ctxA['unit'], new NewChargeData(
        chargeItemId: $ctxA['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 1,
        unitAmount: '35.50',
        idempotencyKey: 'manual:shared-across-properties',
    ));
    expect($unauthorizedReplay->refusal)->toBe(PostingResult::REFUSAL_UNIT_NOT_POSTABLE)
        ->and($unauthorizedReplay->lines)->toBeEmpty()
        ->and(app(ReverseLine::class)($outsider, $first->lines[0])->isRefused())->toBeTrue();

    $leaked = $postCharge(null, $otherUnitA, new NewChargeData(
        chargeItemId: $ctxA['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 1,
        unitAmount: '35.50',
        idempotencyKey: 'manual:shared-across-properties',
    ));
    expect($leaked->refusal)->toBe(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
});

test('manual charges refuse invalid request keys and amounts outside the ledger range', function (): void {
    $ctx = ledgerSetup();
    $postCharge = app(PostCharge::class);

    foreach ([
        ['night:1', '10.00', 1, PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID],
        ['manual:charge:tax:1', '10.00', 1, PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID],
        ['manual:charge', '1e99999999', 1, PostingResult::REFUSAL_AMOUNT_INVALID],
        ['manual:charge', '9999999999.99', 2, PostingResult::REFUSAL_AMOUNT_INVALID],
    ] as [$key, $amount, $quantity, $refusal]) {
        $result = $postCharge(null, $ctx['unit'], new NewChargeData(
            chargeItemId: $ctx['fnbItem']->id,
            transactionCodeId: null,
            description: null,
            quantity: $quantity,
            unitAmount: $amount,
            idempotencyKey: $key,
        ));

        expect($result->refusal)->toBe($refusal);
    }

    expect(FolioLine::query()->where('property_id', $ctx['property']->id)->exists())->toBeFalse();
});

test('closed business date refuses posting and reversal, and payment lines cannot be reversed (C12)', function (): void {
    $ctx = ledgerSetup('2026-12-12');
    $postCharge = app(PostCharge::class);
    $reverseLine = app(ReverseLine::class);

    $posted = $postCharge(null, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 1,
        unitAmount: '35.50',
        idempotencyKey: 'manual:before-close',
    ));
    expect($posted->isRefused())->toBeFalse();

    // Payment-owned lines cannot be reversed via ReverseLine.
    $payment = Payment::factory()->create([
        'property_id' => $ctx['property']->id,
        'folio_id' => $posted->lines[0]->folio_id,
    ]);
    expect($reverseLine(null, $payment->folioLine)->refusal)->toBe(PostingResult::REFUSAL_PAYMENT_LINE);

    // Close the business date.
    BusinessDate::query()
        ->where('property_id', $ctx['property']->id)
        ->update(['status' => BusinessDateStatus::Closed->value, 'closed_at' => now()]);

    $refusedPost = $postCharge(null, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 1,
        unitAmount: '35.50',
        idempotencyKey: 'manual:after-close',
    ));
    $refusedReverse = $reverseLine(null, $posted->lines[0]);

    expect($refusedPost->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($refusedReverse->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE);
});

test('routing precedence selects code > category > all, unit-specific over all-units, and refuses closed target (A3, A4, A7, D1-D3, D5)', function (): void {
    $ctx = ledgerSetup('2026-12-12', 'US');
    $company = Company::factory()->travelAgent()->create([
        'property_id' => $ctx['property']->id,
        'pays_collected_taxes' => false,
    ]);
    $ctx['reservation']->forceFill(['company_id' => $company->id])->save();

    $createFolio = app(CreateFolio::class);
    $router = app(FolioRouter::class);

    $unitFolio = $createFolio($ctx['reservation'], $ctx['unit']);
    expect($router->targetFor($ctx['unit'], $ctx['roomCode'])?->id)->toBe($unitFolio->id);

    $master = $createFolio($ctx['reservation'], null);
    $thirdParty = $createFolio->thirdParty($ctx['reservation'], null, $company->id);

    // All-charges rule for all units -> Master.
    FolioRoutingRule::factory()->create([
        'reservation_id' => $ctx['reservation']->id,
        'reservation_unit_id' => null,
        'category' => null,
        'transaction_code_id' => null,
        'target_folio_id' => $master->id,
        'source' => RoutingRuleSource::BillingMode,
    ]);
    // Category rule for F&B -> Unit folio (beats all-charges).
    FolioRoutingRule::factory()->create([
        'reservation_id' => $ctx['reservation']->id,
        'reservation_unit_id' => null,
        'category' => TransactionCategory::FoodAndBeverage,
        'transaction_code_id' => null,
        'target_folio_id' => $unitFolio->id,
        'source' => RoutingRuleSource::Manual,
    ]);
    // Specific unit + specific F&B code -> ThirdParty (beats category rule).
    FolioRoutingRule::factory()->create([
        'reservation_id' => $ctx['reservation']->id,
        'reservation_unit_id' => $ctx['unit']->id,
        'category' => null,
        'transaction_code_id' => $ctx['fnbCode']->id,
        'target_folio_id' => $thirdParty->id,
        'source' => RoutingRuleSource::Manual,
    ]);

    expect($router->targetFor($ctx['unit'], $ctx['roomCode'])?->id)->toBe($master->id)
        ->and($router->targetFor($ctx['unit'], $ctx['fnbCode'])?->id)->toBe($thirdParty->id);

    // CollectedTaxPayer splits collect_at_check_in tourism tax onto unit folio when company pays room and pays_collected_taxes is false.
    $ttxCode = TransactionCode::factory()->create([
        'property_id' => $ctx['property']->id,
        'code' => 'TTX',
        'kind' => TransactionKind::Tax,
        'category' => TransactionCategory::Tax,
    ]);
    $ttx = Tax::factory()->create([
        'property_id' => $ctx['property']->id,
        'transaction_code_id' => $ttxCode->id,
        'name' => 'Tourism Tax',
        'rate_type' => TaxRateType::Flat,
        'rate' => '10.00',
        'is_inclusive' => false,
        'foreign_guests_only' => true,
        'collect_at_check_in' => true,
        'enabled' => true,
    ]);
    $ttx->applicableTransactionCodes()->attach($ctx['roomCode']->id);

    $collected = app(CollectedTaxPayer::class);
    expect($collected->guestTaxIds($ctx['unit'], $master))->toBe([$ttx->id]);
    $company->update(['pays_collected_taxes' => true]);
    expect($collected->guestTaxIds($ctx['unit'], $master->refresh()))->toBe([]);

    // Post room charge on Master with tourism tax routed to Unit folio, then reverse it: both folios return to 0.00 (D5).
    $taxResult = app(TaxCalculator::class)->calculate($ctx['property'], $ctx['roomCode'], Money::of('200.00', 'MYR'), '1', 'US');
    $lines = app(PostFolioCharge::class)(
        actor: null,
        folio: $master,
        code: $ctx['roomCode'],
        description: 'Room night',
        quantity: 1,
        unitAmount: Money::of('200.00', 'MYR'),
        tax: $taxResult,
        key: 'night:split-tax-test',
        postingDate: '2026-12-12',
        taxFolios: [$ttx->id => $unitFolio],
    );

    $balance = app(FolioBalance::class);
    expect($balance->forFolio($master))->toBe('200.00')
        ->and($balance->forFolio($unitFolio))->toBe('10.00');

    $reversed = app(ReverseLine::class)(null, $lines[0]);
    expect($reversed->isRefused())->toBeFalse()
        ->and($balance->forFolio($master))->toBe('0.00')
        ->and($balance->forFolio($unitFolio))->toBe('0.00');

    // Closing the routed target refuses posting with no silent fallback.
    $thirdParty->forceFill(['status' => FolioStatus::Closed, 'closed_at' => now()])->save();
    $refused = app(PostCharge::class)(null, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['fnbItem']->id,
        transactionCodeId: null,
        description: null,
        quantity: 1,
        unitAmount: '35.50',
        idempotencyKey: 'manual:closed-target',
    ));
    expect($refused->refusal)->toBe(PostingResult::REFUSAL_FOLIO_NOT_OPEN)
        ->and($balance->forFolio($unitFolio))->toBe('0.00');
});

test('posting group rolls back atomically when a child line write fails', function (): void {
    $ctx = ledgerSetup('2026-12-12');
    $folio = app(CreateFolio::class)($ctx['reservation'], $ctx['unit']);

    $sstCode = TransactionCode::factory()->create([
        'property_id' => $ctx['property']->id,
        'code' => 'SST',
        'kind' => TransactionKind::Tax,
        'category' => TransactionCategory::Tax,
    ]);
    $sst = Tax::factory()->create([
        'property_id' => $ctx['property']->id,
        'transaction_code_id' => $sstCode->id,
        'name' => 'SST 8%',
        'rate_type' => TaxRateType::Percent,
        'rate' => '8.00',
        'is_inclusive' => false,
        'enabled' => true,
    ]);
    $sst->applicableTransactionCodes()->attach($ctx['fnbCode']->id);

    // Pre-insert a conflicting tax child key so the second line of the posting group fails its unique constraint.
    FolioLine::factory()->create([
        'property_id' => $ctx['property']->id,
        'folio_id' => $folio->id,
        'transaction_code_id' => $sstCode->id,
        'idempotency_key' => 'atomic-test:tax:'.$sst->id,
    ]);

    $taxResult = app(TaxCalculator::class)->calculate($ctx['property'], $ctx['fnbCode'], Money::of('100.00', 'MYR'), '1', 'MY');

    expect(static fn () => DB::transaction(static fn () => app(PostFolioCharge::class)(
        actor: null,
        folio: $folio,
        code: $ctx['fnbCode'],
        description: 'Atomic charge',
        quantity: 1,
        unitAmount: Money::of('100.00', 'MYR'),
        tax: $taxResult,
        key: 'atomic-test',
        postingDate: '2026-12-12',
    )))->toThrow(QueryException::class);

    // The parent charge line must have rolled back completely.
    expect(FolioLine::query()->where('property_id', $ctx['property']->id)->where('idempotency_key', 'atomic-test')->exists())->toBeFalse();
});

test('concurrent same-key PostCharge requests across two PostgreSQL connections post exactly once', function (): void {
    $database = (string) config('database.connections.pgsql.database');
    config(['database.connections.pgsql_direct' => config('database.connections.pgsql')]);
    $direct = DB::connection('pgsql_direct');

    $previousDefault = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_direct');

    try {
        $ctx = ledgerSetup('2026-12-12');
    } finally {
        DB::setDefaultConnection($previousDefault);
    }

    $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$unit = App\Models\Reservations\ReservationUnit::query()->findOrFail((int) $argv[1]);
$itemId = (int) $argv[2];
$barrierFile = $argv[3];

file_put_contents($barrierFile, '1', FILE_APPEND | LOCK_EX);
$deadline = microtime(true) + 5.0;
while (strlen((string) file_get_contents($barrierFile)) < 2 && microtime(true) < $deadline) {
    usleep(5000);
}

$result = $app->make(App\Actions\Folio\PostCharge::class)(null, $unit, new App\Data\Folio\NewChargeData(
    chargeItemId: $itemId,
    transactionCodeId: null,
    description: null,
    quantity: 1,
    unitAmount: '35.50',
    idempotencyKey: 'manual:concurrent-key-1',
));

echo $result->isRefused() ? 'REFUSED:'.$result->refusal : ($result->replayed ? 'REPLAYED' : 'POSTED');
PHP;

    $barrierFile = tempnam(sys_get_temp_dir(), 'rm_post_barrier_');
    expect($barrierFile)->toBeString();

    try {
        $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'DB_DATABASE' => $database]);
        $args = [PHP_BINARY, '-r', $script, (string) $ctx['unit']->id, (string) $ctx['fnbItem']->id, (string) $barrierFile];
        $p1 = new Process($args, base_path(), $env);
        $p2 = new Process($args, base_path(), $env);
        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $results = [trim($p1->getOutput()), trim($p2->getOutput())];
        sort($results);

        expect($p1->isSuccessful())->toBeTrue($p1->getErrorOutput())
            ->and($p2->isSuccessful())->toBeTrue($p2->getErrorOutput())
            ->and($results)->toBe(['POSTED', 'REPLAYED'])
            ->and($direct->table('folio_lines')->where('property_id', $ctx['property']->id)->where('idempotency_key', 'manual:concurrent-key-1')->count())->toBe(1);
    } finally {
        @unlink((string) $barrierFile);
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
        $direct->table('charge_items')->where('property_id', $ctx['property']->id)->delete();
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
