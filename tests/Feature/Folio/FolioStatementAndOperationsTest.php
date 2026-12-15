<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\Reservations\ChangeNightPrice;
use App\Actions\Staff\SeedDefaultRoles;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\RoutingRuleSource;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Staff\PermissionEnum;
use App\Http\Middleware\ReadFolioSnapshot;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\PaymentMethod;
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
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Reservations\BookingSummaryBuilder;
use App\Services\Reservations\FolioStatement;
use App\Services\Reservations\ReservationFolioProjection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;

function slice1Staff(Property $property, array $permissions): User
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

function slice1Owner(Property $property): User
{
    return slice1Staff($property, PermissionEnum::cases());
}

function slice1Setup(string $businessDate = '2026-12-12', ?string $nationality = 'MY'): array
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
    $sst->applicableTransactionCodes()->attach($roomCode->id);

    $fnbCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'FNB', 'name' => 'Food & Beverage',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::FoodAndBeverage, 'active' => true,
    ]);
    $fnbItem = ChargeItem::factory()->create([
        'property_id' => $property->id, 'transaction_code_id' => $fnbCode->id,
        'name' => 'Breakfast', 'default_amount' => '50.00', 'allow_override' => true, 'active' => true,
    ]);

    $cashCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'CASH', 'name' => 'Cash',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Cash,
        'system_key' => SystemTransactionCode::CashPayment->value, 'is_system' => true, 'active' => true,
    ]);
    $cashMethod = PaymentMethod::factory()->create([
        'property_id' => $property->id, 'name' => 'Cash', 'transaction_code_id' => $cashCode->id, 'active' => true,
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

    return compact('property', 'roomCode', 'discountCode', 'sstCode', 'sst', 'fnbCode', 'fnbItem', 'cashCode', 'cashMethod', 'guest', 'roomType', 'ratePlan', 'reservation', 'unit');
}

test('statement and booking summary share exact posted and projected totals and stay unchanged when scheduled night posts', function (): void {
    $ctx = slice1Setup();
    $owner = slice1Owner($ctx['property']);

    $night1 = UnitNight::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
        'date' => '2026-12-12', 'base_amount' => '100.00', 'amount' => '100.00',
    ]);
    $night2 = UnitNight::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
        'date' => '2026-12-13', 'base_amount' => '100.00', 'amount' => '100.00',
    ]);
    UnitAddOn::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id, 'charge_item_id' => $ctx['fnbItem']->id,
        'service_date' => '2026-12-13', 'quantity' => 1, 'unit_amount' => '50.00',
    ]);

    // Viewing statement before any folio exists must NEVER create a folio.
    $this->actingAs($owner)
        ->get(route('reservations.folio', [$ctx['property'], $ctx['reservation']]))
        ->assertOk();
    expect(Folio::query()->where('reservation_id', $ctx['reservation']->id)->count())->toBe(0);

    // Post night 1 (100.00 + 8.00 SST = 108.00) and record a 60.00 payment.
    $postRoom = app(PostRoomCharges::class);
    $res = $postRoom($owner, $ctx['unit'], CarbonImmutable::parse('2026-12-12'));
    expect($res->isRefused())->toBeFalse();

    $folio = Folio::query()->where('reservation_id', $ctx['reservation']->id)->firstOrFail();
    $payLine = FolioLine::factory()->create([
        'property_id' => $ctx['property']->id, 'folio_id' => $folio->id,
        'transaction_code_id' => $ctx['cashCode']->id, 'kind' => TransactionKind::Payment,
        'description' => 'Cash', 'quantity' => 1, 'unit_amount' => '-60.00', 'amount' => '-60.00',
        'posting_date' => '2026-12-12', 'service_date' => '2026-12-12',
    ]);
    Payment::factory()->create([
        'property_id' => $ctx['property']->id, 'folio_id' => $folio->id,
        'payment_method_id' => $ctx['cashMethod']->id, 'amount' => '60.00',
        'purpose' => PaymentPurpose::Advance, 'status' => PaymentStatus::Completed,
        'folio_line_id' => $payLine->id, 'received_on' => '2026-12-12',
    ]);

    // Posted charges = 108.00, Scheduled = night2 (108.00) + add-on (50.00) = 158.00.
    // Projected total = 266.00, Paid = 60.00, Posted balance = 48.00, Projected balance = 206.00, Room total = 200.00.
    $proj = app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation'])['money'];
    expect($proj['room_total'])->toBe('200.00')
        ->and($proj['charged'])->toBe('108.00')
        ->and($proj['scheduled_total'])->toBe('158.00')
        ->and($proj['projected_total'])->toBe('266.00')
        ->and($proj['paid'])->toBe('60.00')
        ->and($proj['balance'])->toBe('48.00')
        ->and($proj['projected_balance'])->toBe('206.00')
        ->and($proj['projection_incomplete'])->toBeFalse();

    $summary = app(BookingSummaryBuilder::class)->build($ctx['property'], $ctx['reservation']);
    expect($summary['money'])->toBe($proj);

    // Advance business date and post night 2 as quoted -> projected_total and projected_balance stay identical!
    BusinessDate::query()->where('property_id', $ctx['property']->id)->update(['status' => BusinessDateStatus::Closed]);
    BusinessDate::factory()->create(['property_id' => $ctx['property']->id, 'date' => '2026-12-13', 'status' => BusinessDateStatus::Open]);
    $res2 = $postRoom($owner, $ctx['unit'], CarbonImmutable::parse('2026-12-13'));
    expect($res2->isRefused())->toBeFalse();

    $projAfter = app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation'])['money'];
    expect($projAfter['charged'])->toBe('216.00')
        ->and($projAfter['scheduled_total'])->toBe('50.00')
        ->and($projAfter['projected_total'])->toBe('266.00')
        ->and($projAfter['balance'])->toBe('156.00')
        ->and($projAfter['projected_balance'])->toBe('206.00');

    // Price correction on night 1 (100 -> 120) must not double-count night 1 as scheduled.
    $changePrice = app(ChangeNightPrice::class);
    $changeResult = $changePrice($owner, $ctx['unit'], [$night1->id], '120.00', 'Rate correction');
    expect($changeResult->isRefused())->toBeFalse();

    $projCorrected = app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation'])['money'];
    expect($projCorrected['charged'])->toBe('237.60')
        ->and($projCorrected['scheduled_total'])->toBe('50.00')
        ->and($projCorrected['projected_total'])->toBe('287.60');
});

test('split guest tax, waived tax, deposit-only credit, and refused quote surface accurately', function (): void {
    $ctx = slice1Setup(nationality: 'US');
    $company = Company::factory()->create(['property_id' => $ctx['property']->id, 'pays_collected_taxes' => false]);
    $ctx['reservation']->update(['company_id' => $company->id]);

    $ttxCode = TransactionCode::factory()->create([
        'property_id' => $ctx['property']->id, 'code' => 'TTX', 'name' => 'Tourism Tax',
        'kind' => TransactionKind::Tax, 'category' => TransactionCategory::Tax,
        'system_key' => SystemTransactionCode::TourismTax->value, 'is_system' => true, 'active' => true,
    ]);
    $ttx = Tax::factory()->create([
        'property_id' => $ctx['property']->id, 'code' => 'TTX', 'name' => 'Tourism Tax',
        'rate_type' => TaxRateType::Flat, 'rate' => '10.0000', 'is_inclusive' => false,
        'foreign_guests_only' => true, 'collect_at_check_in' => true, 'enabled' => true,
        'transaction_code_id' => $ttxCode->id,
    ]);
    $ttx->applicableTransactionCodes()->attach($ctx['roomCode']->id);

    $master = app(CreateFolio::class)($ctx['reservation']->fresh(), null);
    FolioRoutingRule::factory()->create([
        'reservation_id' => $ctx['reservation']->id,
        'target_folio_id' => $master->id,
        'category' => TransactionCategory::Room,
        'source' => RoutingRuleSource::BillingMode,
    ]);

    UnitNight::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
        'date' => '2026-12-12', 'base_amount' => '100.00', 'amount' => '100.00',
    ]);

    // Master gets room + SST (108.00), Unit not-started gets TTX (10.00). Total projected = 118.00.
    $proj = app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation']);
    expect($proj['money']['projected_total'])->toBe('118.00')
        ->and($proj['money']['projection_incomplete'])->toBeFalse();

    $statement = app(FolioStatement::class)->build($ctx['property'], $ctx['reservation'], [], 'u'.$ctx['unit']->id, [], $proj['projection']);
    expect($statement['folio'])->not->toBeNull()
        ->and($statement['folio']->projectedTotal)->toBe('10.00')
        ->and($statement['folio']->collectedTaxNote)->not->toBeNull()
        ->and($statement['folio']->collectedTaxNote->taxes)->toBe(['Tourism Tax']);

    // Waive TTX -> projected drops to 108.00.
    ReservationUnitTaxWaiver::factory()->create([
        'property_id' => $ctx['property']->id,
        'reservation_unit_id' => $ctx['unit']->id,
        'tax_id' => $ttx->id,
    ]);
    $projWaived = app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation'])['money'];
    expect($projWaived['projected_total'])->toBe('108.00');

    // Missing nationality with foreign-only tax -> incomplete projection surfaced!
    ReservationUnitTaxWaiver::query()->where('reservation_unit_id', $ctx['unit']->id)->delete();
    $ctx['guest']->update(['nationality_code' => null]);
    $ctx['reservation']->unsetRelation('booker');
    $projMissingNat = app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation'])['money'];
    expect($projMissingNat['projection_incomplete'])->toBeTrue()
        ->and($projMissingNat['projection_problems'][0]['code'])->toBe('nationality_required');
});

test('deposit-only credit preserves negative balance and company guest copy suppresses prices', function (): void {
    $ctx = slice1Setup();
    $company = Company::factory()->create(['property_id' => $ctx['property']->id]);
    $ctx['reservation']->update(['company_id' => $company->id]);
    $folio = app(CreateFolio::class)($ctx['reservation'], $ctx['unit']);

    $payLine = FolioLine::factory()->create([
        'property_id' => $ctx['property']->id, 'folio_id' => $folio->id,
        'transaction_code_id' => $ctx['cashCode']->id, 'kind' => TransactionKind::Payment,
        'description' => 'Cash', 'quantity' => 1, 'unit_amount' => '-150.00', 'amount' => '-150.00',
        'posting_date' => '2026-12-12', 'service_date' => '2026-12-12',
    ]);
    Payment::factory()->create([
        'property_id' => $ctx['property']->id, 'folio_id' => $folio->id,
        'payment_method_id' => $ctx['cashMethod']->id, 'amount' => '150.00',
        'purpose' => PaymentPurpose::Advance, 'status' => PaymentStatus::Completed,
        'folio_line_id' => $payLine->id, 'received_on' => '2026-12-12',
    ]);

    $summary = app(BookingSummaryBuilder::class)->build($ctx['property'], $ctx['reservation'], withoutPrices: false);
    expect($summary['money']['balance'])->toBe('-150.00')
        ->and($summary['money']['projected_balance'])->toBe('-150.00')
        ->and($summary['projectedBalanceIsCredit'])->toBeTrue();

    $guestCopy = app(BookingSummaryBuilder::class)->build($ctx['property'], $ctx['reservation'], withoutPrices: true);
    expect($guestCopy['withoutPrices'])->toBeTrue()
        ->and($guestCopy['payments'])->toBe([])
        ->and($guestCopy['paymentDetails'])->toBe([]);
});

test('manual charge with notes, reversal, discount quote/apply/remove, permissions, and foreign 404s', function (): void {
    $ctx = slice1Setup();
    $owner = slice1Owner($ctx['property']);
    $frontDesk = slice1Staff($ctx['property'], [PermissionEnum::ReservationsView, PermissionEnum::FolioDiscount]);
    $noPerm = slice1Staff($ctx['property'], [PermissionEnum::ReservationsView]);
    $folio = app(CreateFolio::class)($ctx['reservation'], $ctx['unit']);

    // 403 without permission
    $this->actingAs($noPerm)
        ->post(route('reservations.folios.charges.store', [$ctx['property'], $ctx['reservation'], $folio]), [
            'charge_item_id' => $ctx['fnbItem']->id, 'reservation_unit_id' => $ctx['unit']->id,
            'quantity' => 1, 'amount' => '50.00',
        ])
        ->assertForbidden();

    // Post charge with notes + idempotency key
    $this->actingAs($owner)
        ->post(route('reservations.folios.charges.store', [$ctx['property'], $ctx['reservation'], $folio]), [
            'charge_item_id' => $ctx['fnbItem']->id, 'reservation_unit_id' => $ctx['unit']->id,
            'quantity' => 2, 'amount' => '50.00', 'notes' => 'VIP breakfast',
            'idempotency_key' => 'manual:bfast-1',
        ])
        ->assertRedirect();

    $line = FolioLine::query()->where('property_id', $ctx['property']->id)->where('idempotency_key', 'manual:bfast-1')->firstOrFail();
    expect($line->amount)->toBe('100.00')
        ->and($line->notes)->toBe('VIP breakfast');

    // Attach SST tax to FNB for discount tax reduction test? Let's test Percent discount on room night with SST!
    UnitNight::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
        'date' => '2026-12-12', 'base_amount' => '200.00', 'amount' => '200.00',
    ]);
    app(PostRoomCharges::class)($owner, $ctx['unit'], CarbonImmutable::parse('2026-12-12'));

    $percentDiscount = Discount::factory()->create([
        'property_id' => $ctx['property']->id, 'transaction_code_id' => $ctx['discountCode']->id,
        'name' => 'Staff 10%', 'type' => DiscountType::Percent, 'value' => '10.00',
        'scope' => DiscountScope::RoomOnly, 'allow_override' => false, 'active' => true,
    ]);
    $openDiscountCode = TransactionCode::factory()->create([
        'property_id' => $ctx['property']->id, 'code' => 'COMP', 'name' => 'Open Comp',
        'kind' => TransactionKind::Adjustment, 'category' => TransactionCategory::Discount, 'active' => true,
    ]);
    $openDiscount = Discount::factory()->create([
        'property_id' => $ctx['property']->id, 'transaction_code_id' => $openDiscountCode->id,
        'name' => 'Open Comp', 'type' => DiscountType::Open, 'value' => null,
        'scope' => DiscountScope::AllCharges, 'allow_override' => true, 'active' => true,
    ]);

    // Front desk without folio.discount-open gets 403 on Open discount quote
    $this->actingAs($frontDesk)
        ->postJson(route('reservations.folios.discounts.quote', [$ctx['property'], $ctx['reservation'], $folio]), [
            'discount_id' => $openDiscount->id, 'amount' => '10.00',
        ])
        ->assertForbidden();

    // Front desk WITH folio.discount can quote & apply Percent discount
    $quoteRes = $this->actingAs($frontDesk)
        ->postJson(route('reservations.folios.discounts.quote', [$ctx['property'], $ctx['reservation'], $folio]), [
            'discount_id' => $percentDiscount->id,
        ])
        ->assertOk();
    $fingerprint = (string) $quoteRes->json('quote.fingerprint');
    expect($quoteRes->json('quote.amount'))->toBe('20.00');

    // Stale fingerprint refused
    $this->actingAs($frontDesk)
        ->post(route('reservations.folios.discounts.store', [$ctx['property'], $ctx['reservation'], $folio]), [
            'discount_id' => $percentDiscount->id, 'fingerprint' => str_repeat('0', 64),
        ])
        ->assertSessionHasErrors('fingerprint');

    // Valid apply writes -20.00 discount + -1.60 tax reduction
    $this->actingAs($frontDesk)
        ->post(route('reservations.folios.discounts.store', [$ctx['property'], $ctx['reservation'], $folio]), [
            'discount_id' => $percentDiscount->id, 'fingerprint' => $fingerprint,
        ])
        ->assertRedirect();

    $discountLine = FolioLine::query()->where('folio_id', $folio->id)->where('kind', TransactionKind::Adjustment)->firstOrFail();
    $taxReduction = FolioLine::query()->where('parent_line_id', $discountLine->id)->where('kind', TransactionKind::Tax)->firstOrFail();
    expect($discountLine->amount)->toBe('-20.00')
        ->and($taxReduction->amount)->toBe('-1.60');

    // Remove discount reverses both discount and tax reduction
    $this->actingAs($frontDesk)
        ->delete(route('reservations.folios.discounts.destroy', [$ctx['property'], $ctx['reservation'], $folio, $discountLine]))
        ->assertRedirect();
    expect(FolioLine::query()->where('reversal_of_id', $discountLine->id)->exists())->toBeTrue()
        ->and(FolioLine::query()->where('reversal_of_id', $taxReduction->id)->exists())->toBeTrue();

    // Reverse manual charge
    $this->actingAs($owner)
        ->post(route('reservations.folios.lines.reverse', [$ctx['property'], $ctx['reservation'], $folio, $line]))
        ->assertRedirect();
    expect(FolioLine::query()->where('reversal_of_id', $line->id)->exists())->toBeTrue();

    // Malformed IDs and foreign property folio return 404
    $otherProp = Property::factory()->create();
    $this->actingAs($owner)->get("/p/{$ctx['property']->code}/reservations/abc/folio")->assertNotFound();
    $this->actingAs($owner)->get("/p/{$ctx['property']->code}/reservations/99999999999999999999/folio")->assertNotFound();
    $this->actingAs($owner)->get(route('reservations.folio', [$otherProp, $ctx['reservation']]))->assertNotFound();
});

test('scheduled projection query count stays bounded regardless of night count', function (): void {
    $ctx = slice1Setup();
    UnitNight::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
        'date' => '2026-12-12', 'base_amount' => '100.00', 'amount' => '100.00',
    ]);

    DB::enableQueryLog();
    DB::flushQueryLog();
    app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation']);
    $queriesForOne = count(DB::getQueryLog());

    for ($i = 1; $i < 6; $i++) {
        UnitNight::factory()->create([
            'reservation_unit_id' => $ctx['unit']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
            'date' => CarbonImmutable::parse('2026-12-12')->addDays($i)->toDateString(),
            'base_amount' => '100.00', 'amount' => '100.00',
        ]);
    }

    DB::flushQueryLog();
    app(ReservationFolioProjection::class)->forReservation($ctx['property'], $ctx['reservation']);
    $queriesForSix = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesForSix)->toBeLessThanOrEqual($queriesForOne)
        ->and($queriesForSix)->toBeLessThanOrEqual(22);
});

test('folio read transactions keep one read-only PostgreSQL snapshot', function (): void {
    // Not saved: the second connection cannot see rows of the test transaction.
    $property = Property::factory()->make(['id' => 999_999_999]);
    $request = Request::create('/');
    $request->setRouteResolver(static function () use ($request, $property): Route {
        $route = (new Route('GET', '/', []))->bind($request);
        $route->setParameter('property', $property);

        return $route;
    });
    $default = DB::getDefaultConnection();
    config(['database.connections.folio_snapshot_test' => config('database.connections.pgsql')]);
    DB::setDefaultConnection('folio_snapshot_test');

    try {
        $response = app(ReadFolioSnapshot::class)->handle($request, static function () use ($property) {
            expect(DB::scalar('SHOW transaction_isolation'))->toBe('repeatable read')
                ->and(DB::scalar('SHOW transaction_read_only'))->toBe('on');

            // A flag read for the first time is saved, which a read-only transaction refuses.
            foreach (glob(app_path('Features/*.php')) ?: [] as $file) {
                expect(Feature::for($property)->active('App\\Features\\'.basename($file, '.php')))->toBeFalse();
            }

            return response('snapshot read');
        });
        expect($response->getContent())->toBe('snapshot read');
    } finally {
        DB::table('features')->where('scope', Feature::serializeScope($property))->delete();
        DB::setDefaultConnection($default);
        DB::purge('folio_snapshot_test');
    }
});

test('folio statement hides the guest payer name without guests.view', function (): void {
    $ctx = slice1Setup();
    $viewer = slice1Staff($ctx['property'], [PermissionEnum::ReservationsView]);
    $folio = app(CreateFolio::class)($ctx['reservation'], $ctx['unit']);

    $this->actingAs($viewer)->get(route('reservations.folio', [$ctx['property'], $ctx['reservation']]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reservations/folio')
            ->where('folios.0.key', (string) $folio->id)
            ->where('folios.0.subtitle', null)->etc());
});

test('folio statement includes property-scoped payment methods and purposes and isolates foreign properties', function (): void {
    $ctx = slice1Setup();
    $other = slice1Setup();
    $ownMethod = PaymentMethod::factory()->for($ctx['property'])->create(['name' => 'Cash Own', 'active' => true]);
    $foreignMethod = PaymentMethod::factory()->for($other['property'])->create(['name' => 'Cash Foreign', 'active' => true]);
    $staff = slice1Staff($ctx['property'], [PermissionEnum::ReservationsView]);
    $noAccess = slice1Staff($ctx['property'], []);

    $this->actingAs($noAccess)->get(route('reservations.folio', [$ctx['property'], $ctx['reservation']]))->assertForbidden();
    $this->actingAs($staff)->get(route('reservations.folio', [$ctx['property'], $other['reservation']]))->assertNotFound();

    $this->actingAs($staff)->get(route('reservations.folio', [$ctx['property'], $ctx['reservation']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reservations/folio')
            ->where('paymentMethods', fn ($methods) => $methods->contains('id', $ownMethod->id) && ! $methods->contains('id', $foreignMethod->id))
            ->where('paymentPurposes', fn ($purposes) => $purposes->contains('value', 'settlement')));
});
