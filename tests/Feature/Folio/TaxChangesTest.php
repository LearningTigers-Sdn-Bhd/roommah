<?php

declare(strict_types=1);

use App\Actions\Folio\AddLineTax;
use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\Folio\RecalculateLineTax;
use App\Actions\Folio\RemoveLineTax;
use App\Actions\Folio\TaxWaiverResult;
use App\Actions\Reservations\RemoveUnitTaxWaiver;
use App\Actions\Reservations\WaiveUnitTax;
use App\Actions\Staff\SeedDefaultRoles;
use App\Data\Folio\NewChargeData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\RoutingRuleSource;
use App\Enums\Reservations\TaxWaiverReason;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Folio\FolioBalance;
use App\Services\Reservations\ReservationFolioProjection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

function taxStaff(Property $property, array $permissions): User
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

function taxSetup(string $businessDate = '2026-12-12', string $nationality = 'US'): array
{
    $property = Property::factory()->create(['country_code' => 'MY']);
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    BusinessDate::factory()->create(['property_id' => $property->id, 'date' => $businessDate, 'status' => BusinessDateStatus::Open]);

    $roomCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'ROOM', 'name' => 'Room Revenue',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::Room,
        'system_key' => SystemTransactionCode::RoomRevenue->value, 'is_system' => true, 'active' => true,
    ]);
    $discountCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'DISC', 'name' => 'Discount',
        'kind' => TransactionKind::Adjustment, 'category' => TransactionCategory::Discount,
        'system_key' => SystemTransactionCode::Discount->value, 'is_system' => true, 'active' => true,
    ]);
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
        'foreign_guests_only' => false, 'collect_at_check_in' => false, 'can_be_waived' => false,
        'enabled' => true, 'transaction_code_id' => $sstCode->id,
    ]);
    $sst->applicableTransactionCodes()->attach($roomCode->id);

    $ttxCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'TTX', 'name' => 'Tourism Tax',
        'kind' => TransactionKind::Tax, 'category' => TransactionCategory::Tax,
        'system_key' => SystemTransactionCode::TourismTax->value, 'is_system' => true, 'active' => true,
    ]);
    $ttx = Tax::factory()->create([
        'property_id' => $property->id, 'code' => 'TTX', 'name' => 'Tourism Tax',
        'rate_type' => TaxRateType::Flat, 'rate' => '10.0000', 'is_inclusive' => false,
        'foreign_guests_only' => true, 'collect_at_check_in' => true, 'can_be_waived' => true,
        'enabled' => true, 'transaction_code_id' => $ttxCode->id,
    ]);
    $ttx->applicableTransactionCodes()->attach($roomCode->id);

    $incCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'INC', 'name' => 'Inclusive Levy 10%',
        'kind' => TransactionKind::Tax, 'category' => TransactionCategory::Tax, 'active' => true,
    ]);
    $incTax = Tax::factory()->create([
        'property_id' => $property->id, 'code' => 'INC', 'name' => 'Inclusive Levy 10%',
        'rate_type' => TaxRateType::Percent, 'rate' => '10.0000', 'is_inclusive' => true,
        'foreign_guests_only' => false, 'collect_at_check_in' => false, 'can_be_waived' => false,
        'enabled' => true, 'transaction_code_id' => $incCode->id,
    ]);

    $guest = Guest::factory()->create(['property_id' => $property->id, 'nationality_code' => $nationality]);
    $roomType = RoomType::factory()->create(['property_id' => $property->id]);
    $ratePlan = RatePlan::factory()->create(['property_id' => $property->id, 'name' => 'BAR']);
    $reservation = Reservation::factory()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id, 'created_at' => $businessDate.' 09:00:00']);
    $unit = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $property->id, 'reservation_id' => $reservation->id,
        'room_type_id' => $roomType->id, 'rate_plan_id' => $ratePlan->id,
        'arrival_date' => $businessDate, 'departure_date' => '2026-12-14',
    ]);

    return compact('property', 'roomCode', 'discountCode', 'fnbCode', 'fnbItem', 'sst', 'ttx', 'incTax', 'guest', 'roomType', 'ratePlan', 'reservation', 'unit');
}

test('waiving a split collected tax reverses posted lines on unit folio and excludes future scheduled nights', function (): void {
    $ctx = taxSetup();
    $owner = taxStaff($ctx['property'], PermissionEnum::cases());
    $company = Company::factory()->create(['property_id' => $ctx['property']->id, 'pays_collected_taxes' => false]);
    $ctx['reservation']->update(['company_id' => $company->id]);

    $master = app(CreateFolio::class)($ctx['reservation']->fresh(), null);
    FolioRoutingRule::factory()->create([
        'reservation_id' => $ctx['reservation']->id, 'target_folio_id' => $master->id,
        'category' => TransactionCategory::Room, 'source' => RoutingRuleSource::BillingMode,
    ]);

    UnitNight::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
        'date' => '2026-12-12', 'base_amount' => '100.00', 'amount' => '100.00',
    ]);
    UnitNight::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
        'date' => '2026-12-13', 'base_amount' => '100.00', 'amount' => '100.00',
    ]);

    // Post night 1 -> Master gets 100 + 8 SST = 108.00; Unit folio gets 10.00 TTX.
    app(PostRoomCharges::class)($owner, $ctx['unit'], CarbonImmutable::parse('2026-12-12'));
    $unitFolio = Folio::query()->where('reservation_unit_id', $ctx['unit']->id)->firstOrFail();

    expect(app(FolioBalance::class)->forFolio($master))->toBe('108.00')
        ->and(app(FolioBalance::class)->forFolio($unitFolio))->toBe('10.00')
        ->and(app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation'])['money']['projected_total'])->toBe('236.00');

    // Waive TTX -> reverses posted 10.00 on unit folio AND excludes TTX from scheduled night 2!
    $waive = app(WaiveUnitTax::class);
    $res = $waive($owner, $ctx['unit'], [$ctx['ttx']->id], TaxWaiverReason::PaidElsewhere, 'Trip.com', 'TRIP-999');
    expect($res->isRefused())->toBeFalse()
        ->and($res->reversedLines)->toBe(1)
        ->and(app(FolioBalance::class)->forFolio($unitFolio))->toBe('0.00')
        ->and(app(FolioBalance::class)->forFolio($master))->toBe('108.00')
        ->and(app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation'])['money']['projected_total'])->toBe('216.00');

    // Duplicate waiver refused!
    $dup = $waive($owner, $ctx['unit'], [$ctx['ttx']->id], TaxWaiverReason::PaidElsewhere, 'Trip.com', 'TRIP-999');
    expect($dup->refusal)->toBe(TaxWaiverResult::REFUSAL_ALREADY_WAIVED);

    // Removing waiver brings TTX back on future scheduled night 2 (posted night 1 stays reversed).
    $rem = app(RemoveUnitTaxWaiver::class)($owner, $ctx['unit'], $ctx['ttx']->id);
    expect($rem->isRefused())->toBeFalse()
        ->and(app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation'])['money']['projected_total'])->toBe('226.00');
});

test('exclusive and inclusive tax addition, removal, recalculation, service date preservation, and closed refusals', function (): void {
    $ctx = taxSetup();
    $owner = taxStaff($ctx['property'], PermissionEnum::cases());
    $noPerm = taxStaff($ctx['property'], [PermissionEnum::ReservationsView]);

    // Post F&B charge (no tax initially) on 2026-12-12.
    $postResult = app(PostCharge::class)($owner, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['fnbItem']->id, transactionCodeId: null, description: null,
        quantity: 1, unitAmount: '100.00', idempotencyKey: 'manual:dinner-1',
    ));
    $charge = $postResult->line();
    expect($charge)->not->toBeNull();
    $folio = $charge->folio;

    // Advance business date to 2026-12-13 so we verify original service_date (2026-12-12) is preserved!
    BusinessDate::query()->where('property_id', $ctx['property']->id)->update(['status' => BusinessDateStatus::Closed]);
    BusinessDate::factory()->create(['property_id' => $ctx['property']->id, 'date' => '2026-12-13', 'status' => BusinessDateStatus::Open]);

    // Adding an INCLUSIVE tax to a posted line is refused (tax_inclusive).
    $addTax = app(AddLineTax::class);
    expect($addTax($owner, $charge, [$ctx['incTax']->id], 'Wrong tax')->refusal)->toBe(PostingResult::REFUSAL_TAX_INCLUSIVE);

    // Adding exclusive SST appends +8.00 tax with service_date = 2026-12-12, posting_date = 2026-12-13.
    $added = $addTax($owner, $charge, [$ctx['sst']->id], 'Missed SST');
    expect($added->isRefused())->toBeFalse()
        ->and($added->lines[0]->amount)->toBe('8.00')
        ->and($added->lines[0]->service_date->toDateString())->toBe('2026-12-12')
        ->and($added->lines[0]->posting_date->toDateString())->toBe('2026-12-13')
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('108.00');

    // Duplicate add of SST refused (tax_already_on_line).
    expect($addTax($owner, $charge, [$ctx['sst']->id], 'Again')->refusal)->toBe(PostingResult::REFUSAL_TAX_ALREADY_ON_LINE);

    // Attach SST to FNB and raise SST rate to 10%, then recalculate -> reverses 8.00 and appends 10.00!
    $ctx['sst']->applicableTransactionCodes()->attach($ctx['fnbCode']->id);
    $ctx['sst']->update(['rate' => '10.0000']);
    $recalc = app(RecalculateLineTax::class)($owner, $charge, 'Rate updated to 10%');
    expect($recalc->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('110.00');

    // Second recalculate with no change refused (tax_unchanged).
    expect(app(RecalculateLineTax::class)($owner, $charge, 'Again')->refusal)->toBe(PostingResult::REFUSAL_TAX_UNCHANGED);

    // Remove the live 10.00 tax line -> balance returns to 100.00.
    $liveTaxLine = FolioLine::query()->where('parent_line_id', $charge->id)->whereDoesntHave('reversal')->whereNull('reversal_of_id')->firstOrFail();
    $removed = app(RemoveLineTax::class)($owner, $charge, [$liveTaxLine->id], 'Exempt guest');
    expect($removed->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('100.00');

    // Closed folio refuses tax changes.
    $folio->update(['status' => FolioStatus::Closed]);
    expect($addTax($owner, $charge, [$ctx['sst']->id], 'Closed')->refusal)->toBe(PostingResult::REFUSAL_FOLIO_NOT_OPEN);

    // Closed business date refuses tax changes.
    $folio->update(['status' => FolioStatus::Open]);
    BusinessDate::query()->where('property_id', $ctx['property']->id)->update(['status' => BusinessDateStatus::Closed]);
    expect($addTax($owner, $charge, [$ctx['sst']->id], 'No open date')->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE);

    // HTTP route permission check (403 without folio.manual).
    $this->actingAs($noPerm)
        ->post(route('reservations.folios.lines.taxes.store', [$ctx['property'], $ctx['reservation'], $folio, $charge]), [
            'tax_ids' => [$ctx['sst']->id], 'reason' => 'Test',
        ])
        ->assertForbidden();
});
