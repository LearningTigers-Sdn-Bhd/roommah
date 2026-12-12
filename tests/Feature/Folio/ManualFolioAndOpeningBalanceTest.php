<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\ManualBatchResult;
use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\Payments\RecordPayment;
use App\Actions\Reservations\ChangeOpeningBalance;
use App\Actions\Reservations\PostManualBatch;
use App\Actions\Reservations\PostOpeningBalance;
use App\Actions\Staff\SeedDefaultRoles;
use App\Data\Folio\NewChargeData;
use App\Data\Payments\NewPaymentData;
use App\Data\Reservations\ManualRowData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\ManualRowType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioManualBatch;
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
use App\Services\Reservations\ManualFolioPreview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function manualStaff(Property $property, array $permissions): User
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

function manualSetup(): array
{
    $property = Property::factory()->create(['country_code' => 'MY']);
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    BusinessDate::factory()->create(['property_id' => $property->id, 'date' => '2026-12-10', 'status' => BusinessDateStatus::Closed]);
    BusinessDate::factory()->create(['property_id' => $property->id, 'date' => '2026-12-12', 'status' => BusinessDateStatus::Open]);

    $fnbCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'FNB', 'name' => 'Food & Beverage',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::FoodAndBeverage, 'active' => true,
    ]);
    $fnbItem = ChargeItem::factory()->create([
        'property_id' => $property->id, 'transaction_code_id' => $fnbCode->id,
        'name' => 'Minibar', 'default_amount' => '50.00', 'allow_override' => true, 'active' => true,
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
    $sst->applicableTransactionCodes()->attach($fnbCode->id);

    $cashCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'CASH', 'name' => 'Cash',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Cash,
        'system_key' => SystemTransactionCode::CashPayment->value, 'is_system' => true, 'active' => true,
    ]);
    $cashMethod = PaymentMethod::factory()->create([
        'property_id' => $property->id, 'name' => 'Cash', 'type' => PaymentMethodType::Cash,
        'transaction_code_id' => $cashCode->id, 'active' => true,
    ]);
    TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'REFUND', 'name' => 'Refund',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Refund,
        'system_key' => SystemTransactionCode::Refund->value, 'is_system' => true, 'active' => true,
    ]);
    TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'OPENING_BAL', 'name' => 'Opening balance',
        'kind' => TransactionKind::Adjustment, 'category' => TransactionCategory::OpeningBalance,
        'system_key' => SystemTransactionCode::OpeningBalance->value, 'is_system' => true, 'active' => true,
    ]);

    $guest = Guest::factory()->create(['property_id' => $property->id, 'nationality_code' => 'MY']);
    $reservation = Reservation::factory()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id, 'created_at' => '2026-12-10 09:00:00']);
    $unit = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $property->id, 'reservation_id' => $reservation->id,
        'arrival_date' => '2026-12-10', 'departure_date' => '2026-12-15',
    ]);
    $folio = app(CreateFolio::class)($reservation, $unit);

    return compact('property', 'fnbItem', 'sst', 'cashMethod', 'guest', 'reservation', 'unit', 'folio');
}

test('manual charge edit recalculates taxes and appends an idempotent reversal and replacement', function (): void {
    $ctx = manualSetup();
    $property = $ctx['property'];
    $reservation = $ctx['reservation'];
    $folio = $ctx['folio'];
    $staff = manualStaff($property, [PermissionEnum::FolioManual]);
    $line = app(PostCharge::class)($staff, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['fnbItem']->id,
        transactionCodeId: null,
        description: 'Minibar',
        quantity: 1,
        unitAmount: '50.00',
        idempotencyKey: 'charge-before-edit',
        folioId: $folio->id,
        serviceDate: '2026-12-11',
    ))->lines[0];
    $parameters = [$property, $reservation, $folio, $line];
    $fieldsUrl = route('reservations.folios.lines.edit.show', $parameters);
    $previewUrl = route('reservations.folios.lines.edit.preview', $parameters);
    $saveUrl = route('reservations.folios.lines.edit', $parameters);
    $fields = ['description' => 'Minibar water', 'amount' => '30.00', 'quantity' => 2, 'tax_ids' => [$ctx['sst']->id]];
    $draft = $fields + ['reason' => 'Correct the items sold', 'idempotency_key' => (string) Str::uuid()];

    $this->actingAs(manualStaff($property, [PermissionEnum::ReservationsView]))
        ->get($fieldsUrl)->assertForbidden();
    $this->postJson($previewUrl, $fields)->assertForbidden();
    $this->post($saveUrl, $draft)->assertForbidden();

    $other = Property::factory()->create();
    $foreign = [$other, $reservation, $folio, $line];
    $this->actingAs(manualStaff($other, [PermissionEnum::FolioManual]))
        ->get(route('reservations.folios.lines.edit.show', $foreign))->assertNotFound();
    $this->postJson(route('reservations.folios.lines.edit.preview', $foreign), $fields)->assertNotFound();
    $this->post(route('reservations.folios.lines.edit', $foreign), $draft)->assertNotFound();

    $this->actingAs($staff)->getJson($fieldsUrl)
        ->assertOk()->assertJsonPath('line.unitAmount', '50.00')->assertJsonPath('line.taxIds', [$ctx['sst']->id]);
    $this->postJson($previewUrl, $fields)->assertOk()
        ->assertJsonPath('preview.before', '54.00')->assertJsonPath('preview.after', '64.80')->assertJsonPath('preview.refusal', null);
    $this->postJson($previewUrl, array_replace($fields, ['tax_ids' => [PHP_INT_MAX]]))->assertOk()
        ->assertJsonPath('preview.refusal', PostingResult::REFUSAL_TAX_NOT_AVAILABLE);

    $this->post($saveUrl, $draft)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($saveUrl, $draft)->assertRedirect()->assertSessionHasNoErrors();
    $lines = FolioLine::query()->where('property_id', $property->id)->where('folio_id', $folio->id);
    $replacement = (clone $lines)->where('idempotency_key', 'edit:'.$line->id)->sole();
    expect($lines->count())->toBe(6)
        ->and(FolioManualBatch::query()->where('property_id', $property->id)->count())->toBe(1)
        ->and($line->refresh()->amount)->toBe('50.00')
        ->and($line->reversal()->sole()->amount)->toBe('-50.00')
        ->and($replacement->description)->toBe('Minibar water')
        ->and($replacement->service_date->toDateString())->toBe('2026-12-11')
        ->and($replacement->posting_date->toDateString())->toBe('2026-12-12')
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('64.80');
});

test('mixed manual batch posts atomically with backdated service dates, detects stale preview, and replays safely', function (): void {
    $ctx = manualSetup();
    $owner = manualStaff($ctx['property'], PermissionEnum::cases());

    // Record an initial 100.00 payment so the mixed batch can include a refund row too.
    $initialPay = app(RecordPayment::class)($owner, $ctx['reservation'], $ctx['folio'], null, new NewPaymentData(
        paymentMethodId: $ctx['cashMethod']->id, purpose: PaymentPurpose::Advance,
        amount: '100.00', reference: null, idempotencyKey: 'init-p-1',
    ))->payment;

    $note = str_repeat('n', 300);
    $rows = [
        new ManualRowData('r1', ManualRowType::Charge, $ctx['folio']->id, '2026-12-11', '50.00', chargeItemId: $ctx['fnbItem']->id, quantity: 1, notes: $note),
        new ManualRowData('r2', ManualRowType::Payment, $ctx['folio']->id, '2026-12-11', '30.00', paymentMethodId: $ctx['cashMethod']->id, purpose: PaymentPurpose::Settlement),
        new ManualRowData('r3', ManualRowType::Refund, $ctx['folio']->id, '2026-12-11', '20.00', paymentId: $initialPay->id),
    ];

    // Preview calculates: before = -100.00, +54.00 charge - 30.00 payment + 20.00 refund = +44.00 -> after = -56.00.
    $preview = app(ManualFolioPreview::class)->preview($ctx['property'], $ctx['reservation'], $ctx['folio'], $rows);
    expect($preview['has_errors'])->toBeFalse()
        ->and($preview['folios'][$ctx['folio']->id]['after'])->toBe('-56.00');

    // Stale preview fingerprint is refused without writing anything.
    $stale = app(PostManualBatch::class)($owner, $ctx['reservation'], $ctx['folio'], 'Paper folio', $rows, 'batch-1', str_repeat('0', 64));
    expect($stale->refusal)->toBe(ManualBatchResult::REFUSAL_STALE_PREVIEW)
        ->and(FolioManualBatch::query()->count())->toBe(0);

    $duplicate = app(PostManualBatch::class)($owner, $ctx['reservation'], $ctx['folio'], 'Duplicate draft keys', [$rows[0], $rows[0]], 'batch-dupe');
    expect($duplicate->refusal)->toBe('duplicate_row_key')
        ->and(FolioManualBatch::query()->count())->toBe(0);

    DB::enableQueryLog();
    // Valid post with matching fingerprint succeeds and preserves backdated service_date vs open business_date.
    $posted = app(PostManualBatch::class)($owner, $ctx['reservation'], $ctx['folio'], 'Paper folio', $rows, 'batch-1', $preview['fingerprint']);
    expect($posted->isRefused())->toBeFalse()
        ->and($posted->replayed)->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($ctx['folio']))->toBe('-56.00');

    $firstLock = collect(DB::getQueryLog())->first(static fn (array $query): bool => str_contains($query['query'], 'for update'));
    DB::disableQueryLog();
    DB::flushQueryLog();
    expect($firstLock['query'])->toContain('"reservation_units"');

    $chargeLine = FolioLine::query()->where('manual_batch_id', $posted->batch->id)->where('kind', TransactionKind::Charge)->firstOrFail();
    expect($chargeLine->service_date->toDateString())->toBe('2026-12-11')
        ->and($chargeLine->posting_date->toDateString())->toBe('2026-12-12')
        ->and($chargeLine->notes)->toBe($note);

    // Replay returns the same batch without writing duplicate rows.
    $replay = app(PostManualBatch::class)($owner, $ctx['reservation'], $ctx['folio'], 'Paper folio', $rows, 'batch-1');
    expect($replay->replayed)->toBeTrue()
        ->and($replay->batch?->id)->toBe($posted->batch->id)
        ->and(app(FolioBalance::class)->forFolio($ctx['folio']))->toBe('-56.00');
});

test('a refused later row in a manual batch rolls back all earlier writes and batch header', function (): void {
    $ctx = manualSetup();
    $owner = manualStaff($ctx['property'], PermissionEnum::cases());

    $rows = [
        new ManualRowData('ok-charge', ManualRowType::Charge, $ctx['folio']->id, '2026-12-11', '50.00', chargeItemId: $ctx['fnbItem']->id),
        new ManualRowData('ok-pay', ManualRowType::Payment, $ctx['folio']->id, '2026-12-11', '20.00', paymentMethodId: $ctx['cashMethod']->id),
        new ManualRowData('bad-refund', ManualRowType::Refund, $ctx['folio']->id, '2026-12-11', '999.00', paymentId: 999999),
    ];

    $res = app(PostManualBatch::class)($owner, $ctx['reservation'], $ctx['folio'], 'Mixed rollback test', $rows, 'batch-rb-1');
    expect($res->isRefused())->toBeTrue()
        ->and($res->rowKey)->toBe('bad-refund')
        ->and(FolioManualBatch::query()->count())->toBe(0)
        ->and(FolioLine::query()->where('folio_id', $ctx['folio']->id)->count())->toBe(0)
        ->and(Payment::query()->where('folio_id', $ctx['folio']->id)->count())->toBe(0);
});

test('opening balance posts signed amount and corrects strictly through append-only ledger entries', function (): void {
    $ctx = manualSetup();
    $owner = manualStaff($ctx['property'], PermissionEnum::cases());
    $noPerm = manualStaff($ctx['property'], [PermissionEnum::ReservationsView]);

    // 403 without folio.manual
    $this->actingAs($noPerm)
        ->post(route('reservations.units.opening-balance.store', [$ctx['property'], $ctx['reservation'], $ctx['unit']]), [
            'amount' => '250.00', 'legacy_number' => 'OLD-77',
        ])
        ->assertForbidden();

    // Post +250.00 opening balance
    $posted = app(PostOpeningBalance::class)($owner, $ctx['unit'], '250.00', 'OLD-77');
    expect($posted->isRefused())->toBeFalse()
        ->and($posted->lines[0]->amount)->toBe('250.00')
        ->and($posted->lines[0]->service_date->toDateString())->toBe('2026-12-10')
        ->and($posted->lines[0]->posting_date->toDateString())->toBe('2026-12-12')
        ->and(app(FolioBalance::class)->forFolio($ctx['folio']))->toBe('250.00');

    // Second opening balance refused (opening_balance_exists)
    expect(app(PostOpeningBalance::class)($owner, $ctx['unit'], '100.00', 'OLD-77')->refusal)
        ->toBe(PostingResult::REFUSAL_OPENING_BALANCE_EXISTS);

    // Correct to -50.00 (credit) via append-only reversal + replacement under one posting_group
    $changed = app(ChangeOpeningBalance::class)($owner, $posted->lines[0], '-50.00', 'Adjusted per old ledger');
    expect($changed->isRefused())->toBeFalse()
        ->and(count($changed->lines))->toBe(2)
        ->and($changed->lines[0]->posting_group)->toBe($changed->lines[1]->posting_group)
        ->and(app(FolioBalance::class)->forFolio($ctx['folio']))->toBe('-50.00');
});
