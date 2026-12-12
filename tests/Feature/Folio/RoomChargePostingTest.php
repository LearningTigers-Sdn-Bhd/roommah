<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostingResult;
use App\Actions\Folio\PostMissedNights;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\Folio\PostScheduledAddOns;
use App\Actions\Folio\ReverseLine;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\RoutingRuleSource;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Companies\Company;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\FolioBalance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * @return array{property: Property, roomCode: TransactionCode, discountCode: TransactionCode, sstCode: TransactionCode, ttxCode: TransactionCode, fnbItem: ChargeItem, ratePlan: RatePlan}
 */
function roomPostingSetup(string $goLive = '2026-12-10', string $today = '2026-12-12'): array
{
    $property = Property::factory()->create(['country_code' => 'MY']);
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);

    for ($d = CarbonImmutable::parse($goLive); $d->lt(CarbonImmutable::parse($today)); $d = $d->addDay()) {
        BusinessDate::factory()->create([
            'property_id' => $property->id,
            'date' => $d->toDateString(),
            'status' => BusinessDateStatus::Closed,
            'closed_at' => now(),
        ]);
    }

    BusinessDate::factory()->create([
        'property_id' => $property->id,
        'date' => $today,
        'status' => BusinessDateStatus::Open,
    ]);

    $roomCode = TransactionCode::factory()->create([
        'property_id' => $property->id,
        'system_key' => SystemTransactionCode::RoomRevenue->value,
        'is_system' => true,
        'code' => 'ROOM',
        'name' => 'Room revenue',
        'kind' => TransactionKind::Charge,
        'category' => TransactionCategory::Room,
        'active' => true,
    ]);
    $discountCode = TransactionCode::factory()->create([
        'property_id' => $property->id,
        'system_key' => SystemTransactionCode::Discount->value,
        'is_system' => true,
        'code' => 'DISCOUNT',
        'name' => 'Discount',
        'kind' => TransactionKind::Adjustment,
        'category' => TransactionCategory::Discount,
        'active' => true,
    ]);
    $sstCode = TransactionCode::factory()->create([
        'property_id' => $property->id,
        'system_key' => SystemTransactionCode::SstTax->value,
        'is_system' => true,
        'code' => 'SST',
        'name' => 'SST',
        'kind' => TransactionKind::Tax,
        'category' => TransactionCategory::Tax,
        'active' => true,
    ]);
    $ttxCode = TransactionCode::factory()->create([
        'property_id' => $property->id,
        'system_key' => SystemTransactionCode::TourismTax->value,
        'is_system' => true,
        'code' => 'TOURISM_TAX',
        'name' => 'Tourism tax',
        'kind' => TransactionKind::Tax,
        'category' => TransactionCategory::Tax,
        'active' => true,
    ]);
    $fnbCode = TransactionCode::factory()->create([
        'property_id' => $property->id,
        'code' => 'FNB',
        'name' => 'Food and beverage',
        'kind' => TransactionKind::Charge,
        'category' => TransactionCategory::FoodAndBeverage,
        'active' => true,
    ]);
    $fnbItem = ChargeItem::factory()->create([
        'property_id' => $property->id,
        'transaction_code_id' => $fnbCode->id,
        'name' => 'Breakfast',
        'default_amount' => '30.00',
        'active' => true,
    ]);
    $ratePlan = RatePlan::factory()->create([
        'property_id' => $property->id,
        'name' => 'Best Available',
    ]);

    return compact('property', 'roomCode', 'discountCode', 'sstCode', 'ttxCode', 'fnbItem', 'ratePlan');
}

test('factory-made stay can be charged, discounted, taxed, routed, replayed, reversed, and balanced to the sen', function (): void {
    $ctx = roomPostingSetup('2026-12-12', '2026-12-12');

    $sst = Tax::factory()->create([
        'property_id' => $ctx['property']->id,
        'transaction_code_id' => $ctx['sstCode']->id,
        'name' => 'SST 8%',
        'rate_type' => TaxRateType::Percent,
        'rate' => '8.00',
        'is_inclusive' => true,
        'foreign_guests_only' => false,
        'enabled' => true,
    ]);
    $ttx = Tax::factory()->create([
        'property_id' => $ctx['property']->id,
        'transaction_code_id' => $ctx['ttxCode']->id,
        'name' => 'Tourism tax',
        'rate_type' => TaxRateType::Flat,
        'rate' => '10.00',
        'is_inclusive' => false,
        'foreign_guests_only' => true,
        'collect_at_check_in' => true,
        'enabled' => true,
    ]);
    $sst->applicableTransactionCodes()->attach($ctx['roomCode']->id);
    $ttx->applicableTransactionCodes()->attach($ctx['roomCode']->id);

    $company = Company::factory()->travelAgent()->create([
        'property_id' => $ctx['property']->id,
        'pays_collected_taxes' => false,
    ]);
    $guest = Guest::factory()->create([
        'property_id' => $ctx['property']->id,
        'nationality_code' => 'GB',
    ]);
    $discount = Discount::factory()->create([
        'property_id' => $ctx['property']->id,
        'transaction_code_id' => $ctx['discountCode']->id,
        'name' => '10% Promo',
        'type' => DiscountType::Percent,
        'value' => '10.00',
    ]);

    $reservation = Reservation::factory()->create([
        'property_id' => $ctx['property']->id,
        'booker_guest_id' => $guest->id,
        'company_id' => $company->id,
    ]);
    $unit = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $ctx['property']->id,
        'reservation_id' => $reservation->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'discount_id' => $discount->id,
        'arrival_date' => '2026-12-12',
        'departure_date' => '2026-12-14',
    ]);

    // Gross = 250.00, stay discount = 10.00 -> net 240.00, booking 10% = 24.00 -> entered 216.00.
    // Inclusive SST 8% on 216.00 -> net 200.00, SST 16.00 (shift = 16.00 -> room line = 250 - 16 = 234.00).
    // Master folio: 234.00 - 10.00 - 24.00 + 16.00 = 216.00. Unit folio: Tourism tax = 10.00.
    UnitNight::factory()->create([
        'reservation_unit_id' => $unit->id,
        'date' => '2026-12-12',
        'rate_plan_id' => $ctx['ratePlan']->id,
        'base_amount' => '250.00',
        'extra_amount' => '0.00',
        'supplement_amount' => '0.00',
        'discount_amount' => '10.00',
        'amount' => '240.00',
    ]);

    $master = app(CreateFolio::class)($reservation, null);
    FolioRoutingRule::factory()->create([
        'reservation_id' => $reservation->id,
        'reservation_unit_id' => null,
        'category' => TransactionCategory::Room,
        'transaction_code_id' => null,
        'target_folio_id' => $master->id,
        'source' => RoutingRuleSource::BillingMode,
    ]);

    $postRoom = app(PostRoomCharges::class);
    $balance = app(FolioBalance::class);
    $date = CarbonImmutable::parse('2026-12-12');

    $guestFolio = app(CreateFolio::class)($reservation, $unit);
    $guestFolio->update(['status' => FolioStatus::Closed]);

    expect($postRoom(null, $unit, $date)->refusal)->toBe(PostingResult::REFUSAL_FOLIO_NOT_OPEN)
        ->and($balance->forFolio($master))->toBe('0.00')
        ->and($balance->forFolio($guestFolio))->toBe('0.00');

    $guestFolio->update(['status' => FolioStatus::Open]);
    $posted = $postRoom(null, $unit, $date);
    expect($posted->isRefused())->toBeFalse()
        ->and($posted->replayed)->toBeFalse()
        ->and($posted->lines)->toHaveCount(5)
        ->and($balance->forFolio($master))->toBe('216.00');

    $unitFolio = $unit->folios()->firstOrFail();
    expect($balance->forFolio($unitFolio))->toBe('10.00');

    // Replay writes nothing and leaves balances unchanged.
    $replayed = $postRoom(null, $unit, $date);
    expect($replayed->replayed)->toBeTrue()
        ->and($balance->forFolio($master))->toBe('216.00')
        ->and($balance->forFolio($unitFolio))->toBe('10.00');

    // Reversing the room line cancels discounts, SST on Master, and Tourism tax on Unit folio to exact 0.00.
    $reversed = app(ReverseLine::class)(null, $posted->lines[0]);
    expect($reversed->isRefused())->toBeFalse()
        ->and($balance->forFolio($master))->toBe('0.00')
        ->and($balance->forFolio($unitFolio))->toBe('0.00');
});

test('PostMissedNights respects go-live bounds, rolls back atomically on failure, and succeeds on retry', function (): void {
    // Go-live is 2026-12-10; today is 2026-12-12.
    $ctx = roomPostingSetup('2026-12-10', '2026-12-12');

    $ttx = Tax::factory()->create([
        'property_id' => $ctx['property']->id,
        'transaction_code_id' => $ctx['ttxCode']->id,
        'name' => 'Tourism tax',
        'rate_type' => TaxRateType::Flat,
        'rate' => '10.00',
        'is_inclusive' => false,
        'foreign_guests_only' => true,
        'enabled' => true,
    ]);
    $ttx->applicableTransactionCodes()->attach($ctx['roomCode']->id);

    // Guest initially has null nationality so tax calculation refuses on first attempt.
    $guest = Guest::factory()->create([
        'property_id' => $ctx['property']->id,
        'nationality_code' => null,
    ]);
    $reservation = Reservation::factory()->create([
        'property_id' => $ctx['property']->id,
        'booker_guest_id' => $guest->id,
    ]);
    $unit = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $ctx['property']->id,
        'reservation_id' => $reservation->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'arrival_date' => '2026-12-09',
        'departure_date' => '2026-12-13',
    ]);

    // 12-09 is before go-live (never charged); 12-10 and 12-11 are missed nights; 12-12 is today (not missed).
    foreach (['2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12'] as $nightDate) {
        UnitNight::factory()->create([
            'reservation_unit_id' => $unit->id,
            'date' => $nightDate,
            'rate_plan_id' => $ctx['ratePlan']->id,
            'base_amount' => '150.00',
            'amount' => '150.00',
        ]);
    }
    $missedAddOn = UnitAddOn::factory()->create([
        'reservation_unit_id' => $unit->id,
        'charge_item_id' => $ctx['fnbItem']->id,
        'quantity' => 2,
        'unit_amount' => '30.00',
        'service_date' => '2026-12-11',
    ]);

    $postRoom = app(PostRoomCharges::class);
    $postMissed = app(PostMissedNights::class);

    // Direct call for pre-go-live date refuses with night_before_go_live.
    expect($postRoom(null, $unit, CarbonImmutable::parse('2026-12-09'))->refusal)
        ->toBe(PostingResult::REFUSAL_NIGHT_BEFORE_GO_LIVE);

    // First PostMissedNights fails due to missing nationality and rolls back cleanly (0 lines written).
    $failed = $postMissed(null, $unit);
    expect($failed->refusal)->toBe(TaxCalculator::REFUSAL_NATIONALITY_REQUIRED)
        ->and(FolioLine::query()->where('property_id', $ctx['property']->id)->count())->toBe(0);

    // Fix nationality and retry: posts 12-10, 12-11, and the 12-11 add-on with posting_date = 12-12 and distinct service_dates.
    $guest->forceFill(['nationality_code' => 'US'])->save();
    $retried = $postMissed(null, $unit);
    expect($retried->isRefused())->toBeFalse()
        ->and($missedAddOn->fresh()->folio_line_id)->not->toBeNull();

    $folio = $unit->folios()->firstOrFail();
    // Two nights * (150 + 10 tax) + add-on (2 * 30) = 320 + 60 = 380.00.
    expect(app(FolioBalance::class)->forFolio($folio))->toBe('380.00');

    $nightLines = FolioLine::query()
        ->where('property_id', $ctx['property']->id)
        ->where('idempotency_key', 'like', 'night:%')
        ->whereNull('parent_line_id')
        ->orderBy('service_date')
        ->get();

    expect($nightLines)->toHaveCount(2)
        ->and($nightLines[0]->service_date->toDateString())->toBe('2026-12-10')
        ->and($nightLines[0]->posting_date->toDateString())->toBe('2026-12-12')
        ->and($nightLines[1]->service_date->toDateString())->toBe('2026-12-11')
        ->and($nightLines[1]->posting_date->toDateString())->toBe('2026-12-12');

    // Replaying PostMissedNights writes nothing further.
    $second = $postMissed(null, $unit);
    expect($second->isRefused())->toBeFalse()
        ->and($second->lines)->toBe([])
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('380.00');
});

test('PostRoomCharges and PostScheduledAddOns enforce eligible states, date bounds, and missing config refusals', function (): void {
    $ctx = roomPostingSetup('2026-12-10', '2026-12-12');
    $postRoom = app(PostRoomCharges::class);
    $postAddOns = app(PostScheduledAddOns::class);

    // Confirmed unit is refused; CheckedOut unit is refused for today but allowed for earlier night.
    $confirmed = ReservationUnit::factory()->create([
        'property_id' => $ctx['property']->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'arrival_date' => '2026-12-12',
        'departure_date' => '2026-12-14',
    ]);
    UnitNight::factory()->create(['reservation_unit_id' => $confirmed->id, 'date' => '2026-12-12', 'rate_plan_id' => $ctx['ratePlan']->id]);

    $checkedOut = ReservationUnit::factory()->checkedOut()->create([
        'property_id' => $ctx['property']->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'arrival_date' => '2026-12-11',
        'departure_date' => '2026-12-13',
    ]);
    UnitNight::factory()->create(['reservation_unit_id' => $checkedOut->id, 'date' => '2026-12-11', 'rate_plan_id' => $ctx['ratePlan']->id]);
    UnitNight::factory()->create(['reservation_unit_id' => $checkedOut->id, 'date' => '2026-12-12', 'rate_plan_id' => $ctx['ratePlan']->id]);

    expect($postRoom(null, $confirmed, CarbonImmutable::parse('2026-12-12'))->refusal)->toBe(PostingResult::REFUSAL_UNIT_NOT_POSTABLE)
        ->and($postRoom(null, $checkedOut, CarbonImmutable::parse('2026-12-12'))->refusal)->toBe(PostingResult::REFUSAL_UNIT_NOT_POSTABLE)
        ->and($postRoom(null, $checkedOut, CarbonImmutable::parse('2026-12-13'))->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($postRoom(null, $checkedOut, CarbonImmutable::parse('2026-12-11'))->isRefused())->toBeFalse();

    // Scheduled add-ons post once for today's CheckedIn units and skip Confirmed/other dates.
    $checkedIn = ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $ctx['property']->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'arrival_date' => '2026-12-12',
        'departure_date' => '2026-12-14',
    ]);
    $todayAddOn = UnitAddOn::factory()->create([
        'reservation_unit_id' => $checkedIn->id,
        'charge_item_id' => $ctx['fnbItem']->id,
        'quantity' => 1,
        'unit_amount' => '30.00',
        'service_date' => '2026-12-12',
    ]);
    UnitAddOn::factory()->create([
        'reservation_unit_id' => $confirmed->id,
        'charge_item_id' => $ctx['fnbItem']->id,
        'quantity' => 1,
        'unit_amount' => '30.00',
        'service_date' => '2026-12-12',
    ]);

    $firstRun = $postAddOns(null, $ctx['property'], CarbonImmutable::parse('2026-12-12'));
    expect($firstRun)->toHaveKey($todayAddOn->id)
        ->and($firstRun[$todayAddOn->id]->isRefused())->toBeFalse()
        ->and($postAddOns(null, $ctx['property'], CarbonImmutable::parse('2026-12-12')))->toBe([])
        ->and($postAddOns(null, $ctx['property'], CarbonImmutable::parse('2026-12-13')))->toBe([]);

    // Missing RoomRevenue system code refuses with actionable message.
    $ctx['roomCode']->forceFill(['active' => false])->save();
    UnitNight::factory()->create(['reservation_unit_id' => $checkedIn->id, 'date' => '2026-12-12', 'rate_plan_id' => $ctx['ratePlan']->id]);
    $missingCode = $postRoom(null, $checkedIn, CarbonImmutable::parse('2026-12-12'));
    expect($missingCode->refusal)->toBe(PostingResult::REFUSAL_MISSING_TRANSACTION_CODE)
        ->and($missingCode->message)->not->toBeEmpty();
});

test('concurrent PostRoomCharges retries across two PostgreSQL connections post exactly once', function (): void {
    $database = (string) config('database.connections.pgsql.database');
    config(['database.connections.pgsql_direct' => config('database.connections.pgsql')]);
    $direct = DB::connection('pgsql_direct');

    $previousDefault = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_direct');

    try {
        $ctx = roomPostingSetup('2026-12-12', '2026-12-12');
        $unit = ReservationUnit::factory()->checkedIn()->create([
            'property_id' => $ctx['property']->id,
            'rate_plan_id' => $ctx['ratePlan']->id,
            'arrival_date' => '2026-12-12',
            'departure_date' => '2026-12-14',
        ]);
        $night = UnitNight::factory()->create([
            'reservation_unit_id' => $unit->id,
            'date' => '2026-12-12',
            'rate_plan_id' => $ctx['ratePlan']->id,
            'base_amount' => '180.00',
            'amount' => '180.00',
        ]);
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

$result = $app->make(App\Actions\Folio\PostRoomCharges::class)(null, $unit, Carbon\CarbonImmutable::parse('2026-12-12'));
echo $result->isRefused() ? 'REFUSED:'.$result->refusal : ($result->replayed ? 'REPLAYED' : 'POSTED');
PHP;

    $barrierFile = tempnam(sys_get_temp_dir(), 'rm_night_barrier_');
    expect($barrierFile)->toBeString();

    try {
        $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'DB_DATABASE' => $database]);
        $args = [PHP_BINARY, '-r', $script, (string) $unit->id, (string) $barrierFile];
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
            ->and($direct->table('folio_lines')->where('property_id', $ctx['property']->id)->where('idempotency_key', 'night:'.$night->id)->count())->toBe(1);
    } finally {
        @unlink((string) $barrierFile);
        $direct->statement('ALTER TABLE folio_lines DISABLE TRIGGER folio_lines_immutable');
        $direct->table('folio_lines')->where('property_id', $ctx['property']->id)->delete();
        $direct->statement('ALTER TABLE folio_lines ENABLE TRIGGER folio_lines_immutable');
        $direct->table('folios')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('document_sequences')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('property_document_prefix_histories')->where('property_id', $ctx['property']->id)->delete();
        $direct->table('unit_nights')->where('reservation_unit_id', $unit->id)->delete();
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
