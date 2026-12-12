<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\MoveFolioCredit;
use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\Folio\ReverseLine;
use App\Actions\Folio\RoutingRuleResult;
use App\Actions\Folio\SplitLine;
use App\Actions\Folio\TransferLines;
use App\Actions\Folio\UndoCreditMove;
use App\Actions\Payments\RecordPayment;
use App\Actions\Reservations\CreateRoutingRule;
use App\Actions\Reservations\MoveCharges;
use App\Actions\Reservations\RemoveRoutingRule;
use App\Actions\Staff\SeedDefaultRoles;
use App\Data\Folio\NewChargeData;
use App\Data\Folio\SplitPartData;
use App\Data\Payments\NewPaymentData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\RoutingRuleSource;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Folio\FolioBalance;
use App\Services\Folio\FolioRouter;
use App\Services\Reservations\MoveChargesPreview;
use Illuminate\Support\Str;

function routeStaff(Property $property, array $permissions): User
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

function routeSetup(string $businessDate = '2026-12-12'): array
{
    $property = Property::factory()->create(['country_code' => 'MY']);
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    BusinessDate::factory()->create(['property_id' => $property->id, 'date' => $businessDate, 'status' => BusinessDateStatus::Open]);

    $fnbCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'FNB', 'name' => 'Food & Beverage',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::FoodAndBeverage, 'active' => true,
    ]);
    $fnbItem = ChargeItem::factory()->create([
        'property_id' => $property->id, 'transaction_code_id' => $fnbCode->id,
        'name' => 'Dinner', 'default_amount' => '100.00', 'allow_override' => true, 'active' => true,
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
        'property_id' => $property->id, 'code' => 'CREDIT_TRANSFER', 'name' => 'Credit transfer',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Other,
        'system_key' => SystemTransactionCode::FolioTransfer->value, 'is_system' => true, 'active' => true,
    ]);

    $guest = Guest::factory()->create(['property_id' => $property->id, 'nationality_code' => 'MY']);
    $reservation = Reservation::factory()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id, 'created_at' => $businessDate.' 09:00:00']);
    $unit1 = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $property->id, 'reservation_id' => $reservation->id,
        'arrival_date' => $businessDate, 'departure_date' => '2026-12-15',
    ]);
    $unit2 = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $property->id, 'reservation_id' => $reservation->id,
        'arrival_date' => $businessDate, 'departure_date' => '2026-12-15',
    ]);

    $master = app(CreateFolio::class)($reservation, null);
    $folio1 = app(CreateFolio::class)($reservation, $unit1);
    $folio2 = app(CreateFolio::class)($reservation, $unit2);

    return compact('property', 'fnbCode', 'fnbItem', 'sst', 'cashMethod', 'guest', 'reservation', 'unit1', 'unit2', 'master', 'folio1', 'folio2');
}

test('routing rules respect specificity, refuse BillingMode removal, and only affect future postings', function (): void {
    $ctx = routeSetup();
    $owner = routeStaff($ctx['property'], PermissionEnum::cases());

    $billingRule = app(CreateRoutingRule::class)($ctx['reservation'], $ctx['master'], RoutingRuleSource::BillingMode, null, TransactionCategory::FoodAndBeverage, null)->rule;
    expect($billingRule)->not->toBeNull();

    // Removing a BillingMode rule is refused.
    expect(app(RemoveRoutingRule::class)($owner, $billingRule)->refusal)->toBe(RoutingRuleResult::REFUSAL_RULE_NOT_MANUAL);

    // Code-specific rule for unit1 wins over all-units category rule.
    $manualRule = app(CreateRoutingRule::class)->manual($owner, $ctx['reservation'], $ctx['folio2'], $ctx['unit1']->id, null, $ctx['fnbCode']->id)->rule;
    expect($manualRule)->not->toBeNull()
        ->and(app(FolioRouter::class)->targetFor($ctx['unit1'], $ctx['fnbCode'])?->id)->toBe($ctx['folio2']->id)
        ->and(app(FolioRouter::class)->targetFor($ctx['unit2'], $ctx['fnbCode'])?->id)->toBe($ctx['master']->id);

    // Removing the Manual rule succeeds.
    expect(app(RemoveRoutingRule::class)($owner, $manualRule)->isRefused())->toBeFalse()
        ->and(app(FolioRouter::class)->targetFor($ctx['unit1'], $ctx['fnbCode'])?->id)->toBe($ctx['master']->id);
});

test('move charges preview and execution agree across folios, roll back on invalid line, and enforce 200/201 limit', function (): void {
    $ctx = routeSetup();
    $owner = routeStaff($ctx['property'], PermissionEnum::cases());

    $l1 = app(PostCharge::class)($owner, $ctx['unit1'], new NewChargeData($ctx['fnbItem']->id, null, 'Dinner 1', 1, '100.00', 'manual:m-1', folioId: $ctx['folio1']->id))->line();
    $l2 = app(PostCharge::class)($owner, $ctx['unit2'], new NewChargeData($ctx['fnbItem']->id, null, 'Dinner 2', 1, '50.00', 'manual:m-2', folioId: $ctx['folio2']->id))->line();
    $pay = app(RecordPayment::class)($owner, $ctx['reservation'], $ctx['folio1'], null, new NewPaymentData($ctx['cashMethod']->id, PaymentPurpose::Settlement, '50.00', null, 'pay-m-1'))->payment;

    // Preview moving l1 (108.00) and l2 (54.00) to Master -> Master 0 -> 162.00, folio1 58.00 -> -50.00, folio2 54.00 -> 0.00.
    $preview = app(MoveChargesPreview::class)->preview($ctx['reservation'], $ctx['master'], [$l1->id, $l2->id]);
    expect($preview['balances'][$ctx['master']->id]['after'])->toBe('162.00')
        ->and($preview['balances'][$ctx['folio1']->id]['after'])->toBe('-50.00')
        ->and($preview['balances'][$ctx['folio2']->id]['after'])->toBe('0.00');

    // Mixing a payment line with valid charges refuses and rolls back the ENTIRE move!
    $mixed = app(MoveCharges::class)($owner, $ctx['reservation'], $ctx['master'], [$l1->id, $pay->folio_line_id]);
    expect($mixed->refusal)->toBe(PostingResult::REFUSAL_PAYMENT_LINE)
        ->and(app(FolioBalance::class)->forFolio($ctx['master']))->toBe('0.00')
        ->and(app(FolioBalance::class)->forFolio($ctx['folio1']))->toBe('58.00');

    // Valid move matches preview balances identically.
    $moved = app(MoveCharges::class)($owner, $ctx['reservation'], $ctx['master'], [$l1->id, $l2->id]);
    expect($moved->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($ctx['master']))->toBe($preview['balances'][$ctx['master']->id]['after'])
        ->and(app(FolioBalance::class)->forFolio($ctx['folio1']))->toBe($preview['balances'][$ctx['folio1']->id]['after'])
        ->and(app(FolioBalance::class)->forFolio($ctx['folio2']))->toBe($preview['balances'][$ctx['folio2']->id]['after']);

    // Second staff attempting to move the already-moved line is refused (line_not_transferable).
    $secondMove = app(MoveCharges::class)($owner, $ctx['reservation'], $ctx['folio2'], [$l1->id]);
    expect($secondMove->refusal)->toBe(PostingResult::REFUSAL_LINE_NOT_TRANSFERABLE);

    // 201 lines refused with too_many_lines; 200 lines passes.
    $manyLines = [];
    for ($i = 1; $i <= 201; $i++) {
        $manyLines[] = FolioLine::factory()->create([
            'property_id' => $ctx['property']->id, 'folio_id' => $ctx['folio1']->id,
            'transaction_code_id' => $ctx['fnbCode']->id, 'kind' => TransactionKind::Charge,
            'description' => 'Item '.$i, 'quantity' => 1, 'unit_amount' => '1.00', 'amount' => '1.00',
            'posting_date' => '2026-12-12', 'service_date' => '2026-12-12',
        ]);
    }
    expect(app(TransferLines::class)($owner, $manyLines, $ctx['master'])->refusal)->toBe(PostingResult::REFUSAL_TOO_MANY_LINES);
    expect(app(TransferLines::class)($owner, array_slice($manyLines, 0, 200), $ctx['master'])->isRefused())->toBeFalse();
});

test('split line preserves exact charge and tax totals across folios', function (): void {
    $ctx = routeSetup();
    $owner = routeStaff($ctx['property'], PermissionEnum::cases());

    // 100.00 + 8.00 SST = 108.00 on folio1.
    $line = app(PostCharge::class)($owner, $ctx['unit1'], new NewChargeData($ctx['fnbItem']->id, null, 'Shared Dinner', 1, '100.00', 'manual:split-1', folioId: $ctx['folio1']->id))->line();
    expect(app(FolioBalance::class)->forFolio($ctx['folio1']))->toBe('108.00');

    // Split 60.00 to folio1 and 40.00 to folio2 -> 64.80 on folio1 + 43.20 on folio2 = 108.00 exact!
    $res = app(SplitLine::class)($owner, $line, [
        new SplitPartData($ctx['folio1']->id, '60.00'),
        new SplitPartData($ctx['folio2']->id, '40.00'),
    ], 'Guest split dinner');

    expect($res->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($ctx['folio1']))->toBe('64.80')
        ->and(app(FolioBalance::class)->forFolio($ctx['folio2']))->toBe('43.20');
});

test('credit move, undo, and SEC-14 cross-property key isolation work cleanly', function (): void {
    $ctx1 = routeSetup();
    $owner1 = routeStaff($ctx1['property'], PermissionEnum::cases());

    // Master has -200.00 credit, folio1 owes 108.00.
    app(RecordPayment::class)($owner1, $ctx1['reservation'], $ctx1['master'], null, new NewPaymentData($ctx1['cashMethod']->id, PaymentPurpose::Advance, '200.00', null, 'adv-c-1'));
    app(PostCharge::class)($owner1, $ctx1['unit1'], new NewChargeData($ctx1['fnbItem']->id, null, 'Dinner', 1, '100.00', 'manual:c-1', folioId: $ctx1['folio1']->id));

    $move = app(MoveFolioCredit::class);
    $res1 = $move($owner1, $ctx1['master'], [['folio_id' => $ctx1['folio1']->id, 'amount' => '108.00']], 'Apply advance', 'shared-credit-key');
    expect($res1->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($ctx1['master']))->toBe('-92.00')
        ->and(app(FolioBalance::class)->forFolio($ctx1['folio1']))->toBe('0.00');

    // Same-key replay within same property & scope returns original lines.
    $replay = $move($owner1, $ctx1['master'], [['folio_id' => $ctx1['folio1']->id, 'amount' => '108.00']], 'Apply advance', 'shared-credit-key');
    expect($replay->replayed)->toBeTrue()
        ->and(count($replay->lines))->toBe(2);

    // SEC-14: Another property using the EXACT SAME key cannot replay property 1's lines and posts its own cleanly!
    $ctx2 = routeSetup();
    $owner2 = routeStaff($ctx2['property'], PermissionEnum::cases());
    app(RecordPayment::class)($owner2, $ctx2['reservation'], $ctx2['master'], null, new NewPaymentData($ctx2['cashMethod']->id, PaymentPurpose::Advance, '200.00', null, 'adv-c-2'));
    app(PostCharge::class)($owner2, $ctx2['unit1'], new NewChargeData($ctx2['fnbItem']->id, null, 'Dinner', 1, '100.00', 'manual:c-2', folioId: $ctx2['folio1']->id));

    $res2 = $move($owner2, $ctx2['master'], [['folio_id' => $ctx2['folio1']->id, 'amount' => '108.00']], 'Other property', 'shared-credit-key');
    expect($res2->isRefused())->toBeFalse()
        ->and($res2->replayed)->toBeFalse()
        ->and($res2->lines[0]->property_id)->toBe($ctx2['property']->id)
        ->and(app(FolioBalance::class)->forFolio($ctx2['folio1']))->toBe('0.00');

    // A generic reversal cannot tear apart the transfer.
    expect(app(ReverseLine::class)($owner1, $res1->lines[0])->refusal)->toBe(PostingResult::REFUSAL_PAYMENT_LINE)
        ->and(app(FolioBalance::class)->forFolio($ctx1['master']))->toBe('-92.00');

    $modified = $move($owner1, $ctx1['master'], [['folio_id' => $ctx1['folio1']->id, 'amount' => '50.00']], 'Different request', 'shared-credit-key');
    expect($modified->refusal)->toBe(PostingResult::REFUSAL_TRANSFER_INVALID);

    // Undo credit move restores balances on property 1.
    $undo = app(UndoCreditMove::class)($owner1, $res1->lines[0]);
    expect($undo->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($ctx1['master']))->toBe('-200.00')
        ->and(app(FolioBalance::class)->forFolio($ctx1['folio1']))->toBe('108.00');
});

test('splitting cannot change a posted tax total through rounding', function (): void {
    $ctx = routeSetup();
    $owner = routeStaff($ctx['property'], PermissionEnum::cases());
    $line = app(PostCharge::class)($owner, $ctx['unit1'], new NewChargeData(
        $ctx['fnbItem']->id, null, 'Small charge', 1, '0.12', 'manual:split-rounding', folioId: $ctx['folio1']->id,
    ))->line();

    expect(app(FolioBalance::class)->forFolio($ctx['folio1']))->toBe('0.13');
    $split = app(SplitLine::class)($owner, $line, [
        new SplitPartData($ctx['folio1']->id, '0.06'),
        new SplitPartData($ctx['folio2']->id, '0.06'),
    ], 'Split into equal parts');

    expect($split->refusal)->toBe(PostingResult::REFUSAL_SPLIT_TOTAL_MISMATCH)
        ->and($line->reversal()->exists())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($ctx['folio1']))->toBe('0.13')
        ->and(app(FolioBalance::class)->forFolio($ctx['folio2']))->toBe('0.00');
});
