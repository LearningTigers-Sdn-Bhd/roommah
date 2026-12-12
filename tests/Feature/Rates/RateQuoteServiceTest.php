<?php

declare(strict_types=1);

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\Weekday;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Rates\Rate;
use App\Models\Rates\RateHourPrice;
use App\Models\Rates\RateOccupancyPrice;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanChildPrice;
use App\Models\Rooms\RoomType;
use App\Services\Rates\RateQuote;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use Illuminate\Support\Facades\Date;
use Tests\Support\PropertyTestHelper;

/**
 * @param  array<string, mixed>  $planAttributes
 * @return array{0: Property, 1: RatePlan, 2: RoomType}
 */
function quoteFixture(array $planAttributes = [], bool $bed = false): array
{
    $property = PropertyTestHelper::createProperty();
    $property->ageGroups()->delete();
    $plan = RatePlan::factory()->for($property)->create($planAttributes);
    $roomType = $bed
        ? RoomType::factory()->bed()->for($property)->create()
        : RoomType::factory()->for($property)->create(['base_occupancy' => 2, 'max_adults' => 6]);
    $plan->roomTypes()->attach($roomType);

    return [$property, $plan, $roomType];
}

function addNightRate(RatePlan $plan, RoomType $roomType, string $date, ?string $amount = '200.00', array $extra = []): Rate
{
    return Rate::factory()->forPlanAndRoom($plan, $roomType)->create(array_merge([
        'date' => $date,
        'amount' => $amount,
    ], $extra));
}

/** @param list<int> $childAges */
function runQuote(
    RatePlan $plan,
    RoomType $roomType,
    int $adults = 2,
    array $childAges = [],
    int $beds = 1,
    string $arrival = '2026-11-02',
    string $departure = '2026-11-03',
): RateQuote {
    return app(RateQuoteService::class)->quote(new RateQuoteRequest(
        $plan->fresh(),
        $roomType,
        Date::parse($arrival),
        Date::parse($departure),
        $adults,
        $childAges,
        $beds,
    ));
}

test('per-room quote fixtures match estatell expectations', function (int $adults, array $childAges, bool $withOverride, string $expectedBase, string $expectedExtra, string $expectedTotal) {
    [$property, $plan, $roomType] = quoteFixture(['extra_adult_amount' => '40.00', 'extra_child_amount' => '25.00']);
    $rate = addNightRate($plan, $roomType, '2026-11-02', '200.00');
    PropertyAgeGroup::factory()->for($property)->create(['label' => 'Child', 'min_age' => 0, 'max_age' => 11]);

    if ($withOverride) {
        RateOccupancyPrice::factory()->for($rate)->create(['adults' => 3, 'amount' => '280.00']);
    }

    $quote = runQuote($plan, $roomType, adults: $adults, childAges: $childAges);

    expect($quote->isRefused())->toBeFalse()
        ->and((string) $quote->nights[0]->base->getAmount())->toBe($expectedBase)
        ->and((string) $quote->nights[0]->extra->getAmount())->toBe($expectedExtra)
        ->and((string) $quote->total->getAmount())->toBe($expectedTotal);
})->with([
    'base occupancy only' => [2, [], false, '200.00', '0.00', '200.00'],
    'extra adult + child without override' => [3, [6], false, '200.00', '65.00', '265.00'],
    'occupancy override replaces room + extra adult' => [3, [], true, '280.00', '0.00', '280.00'],
    'occupancy override still charges flat child fee' => [3, [6], true, '280.00', '25.00', '305.00'],
    'adults without matching override fall back to room + extra adults' => [5, [], true, '200.00', '120.00', '320.00'],
    'child past age group counts as adult' => [2, [12], false, '200.00', '40.00', '240.00'],
]);

test('per-guest quote fixtures match estatell for occupancy, single supplement, child bands, and half-up rounding', function (int $adults, array $childAges, string $expectedBase, string $expectedExtra, string $expectedSupplement, string $expectedTotal) {
    [$property, $plan, $roomType] = quoteFixture(['pricing_basis' => PricingBasis::PerGuest, 'single_supplement' => '30.00']);
    $rate = addNightRate($plan, $roomType, '2026-11-02', '400.00');
    RateOccupancyPrice::factory()->for($rate)->create(['adults' => 2, 'amount' => '600.00']);

    $infant = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
    $child = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Child', 'min_age' => 4, 'max_age' => 11]);
    RatePlanChildPrice::factory()->for($plan)->for($infant, 'ageGroup')->create(['pricing' => AgeBandPricing::Free, 'value' => null]);
    RatePlanChildPrice::factory()->for($plan)->for($child, 'ageGroup')->create(['pricing' => AgeBandPricing::Percent, 'value' => '50.00']);

    $quote = runQuote($plan, $roomType, adults: $adults, childAges: $childAges);

    expect($quote->isRefused())->toBeFalse()
        ->and((string) $quote->nights[0]->base->getAmount())->toBe($expectedBase)
        ->and((string) $quote->nights[0]->extra->getAmount())->toBe($expectedExtra)
        ->and((string) $quote->nights[0]->supplement->getAmount())->toBe($expectedSupplement)
        ->and((string) $quote->total->getAmount())->toBe($expectedTotal);
})->with([
    'doc example: 2 adults + infant(2) + child(8)' => [2, [2, 8], '600.00', '200.00', '0.00', '800.00'],
    '1 adult alone pays single supplement' => [1, [], '400.00', '0.00', '30.00', '430.00'],
    '1 adult + infant at upper boundary (3) still pays single supplement' => [1, [3], '400.00', '0.00', '30.00', '430.00'],
    '1 adult + child at lower boundary (4) waives single supplement' => [1, [4], '400.00', '200.00', '0.00', '600.00'],
    '1 adult + child at upper boundary (11)' => [1, [11], '400.00', '200.00', '0.00', '600.00'],
    '1 adult + age 12 counts as 2 adults (uses 2-adult override)' => [1, [12], '600.00', '0.00', '0.00', '600.00'],
]);

test('per-guest fixed child price, 1-adult percent base with half-up rounding, and missing child price refusal', function () {
    [$property, $plan, $roomType] = quoteFixture(['pricing_basis' => PricingBasis::PerGuest, 'single_supplement' => '30.00']);
    $rate = addNightRate($plan, $roomType, '2026-11-02', '100.05');
    $child = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Child', 'min_age' => 0, 'max_age' => 11]);

    // Missing child price row refuses with date.
    $missing = runQuote($plan, $roomType, adults: 2, childAges: [5]);
    expect($missing->isRefused())->toBeTrue()
        ->and($missing->refusal)->toBe(RateQuote::REFUSAL_CHILD_PRICE_MISSING)
        ->and($missing->refusalDate?->toDateString())->toBe('2026-11-02');

    // Percent rounds half up: 100.05 * 50% = 50.025 -> 50.03. With single age group, sharing with child waives supplement.
    $childRow = RatePlanChildPrice::factory()->for($plan)->for($child, 'ageGroup')->create([
        'pricing' => AgeBandPricing::Percent,
        'value' => '50.00',
    ]);

    $percentQuote = runQuote($plan, $roomType, adults: 1, childAges: [5]);
    expect((string) $percentQuote->nights[0]->extra->getAmount())->toBe('50.03')
        ->and((string) $percentQuote->nights[0]->supplement->getAmount())->toBe('0.00')
        ->and((string) $percentQuote->total->getAmount())->toBe('150.08');

    // 1-adult occupancy override becomes the percent base for children.
    RateOccupancyPrice::factory()->for($rate)->create(['adults' => 1, 'amount' => '120.05']);
    $overridePercentQuote = runQuote($plan, $roomType, adults: 1, childAges: [5]);
    expect((string) $overridePercentQuote->nights[0]->extra->getAmount())->toBe('60.03');

    // Fixed child price.
    $childRow->update(['pricing' => AgeBandPricing::Fixed, 'value' => '35.00']);
    $fixedQuote = runQuote($plan, $roomType, adults: 2, childAges: [5]);
    expect((string) $fixedQuote->total->getAmount())->toBe('235.10');
});

test('per-bed multiplies by beds sold and allows a child bed', function () {
    [, $plan, $roomType] = quoteFixture(['pricing_basis' => PricingBasis::PerBed], bed: true);
    addNightRate($plan, $roomType, '2026-11-02', '45.00');
    addNightRate($plan, $roomType, '2026-11-03', '45.00');

    expect((string) runQuote($plan, $roomType, adults: 1, beds: 3, departure: '2026-11-04')->total->getAmount())->toBe('270.00')
        ->and((string) runQuote($plan, $roomType, adults: 0, childAges: [8], beds: 1, departure: '2026-11-03')->total->getAmount())->toBe('45.00');
});

test('day-use quotes exact date and duration and refuses hour limits, missing hour price, and stop sell', function () {
    [$property, $dayUse, $roomType] = quoteFixture([
        'pricing_basis' => PricingBasis::DayUse,
        'day_use_min_hours' => 2,
        'day_use_max_hours' => 6,
    ]);
    $basic = RatePlan::factory()->for($property)->create();
    $basic->roomTypes()->attach($roomType);

    $date = Date::parse('2026-11-02');
    $rate = addNightRate($dayUse, $roomType, '2026-11-02', null);
    RateHourPrice::factory()->create(['rate_id' => $rate->id, 'hours' => 4, 'amount' => '100.00']);

    $stoppedRate = addNightRate($dayUse, $roomType, '2026-11-03', null, ['stop_sell' => true]);
    RateHourPrice::factory()->create(['rate_id' => $stoppedRate->id, 'hours' => 4, 'amount' => '100.00']);

    $service = app(RateQuoteService::class);

    expect((string) $service->quoteDayUse($roomType, $dayUse, $date, 4)->amount->getAmount())->toBe('100.00')
        ->and($service->quoteDayUse($roomType, $dayUse, $date, 3)->refusal)->toBe(RateQuote::REFUSAL_NO_HOUR_PRICE)
        ->and($service->quoteDayUse($roomType, $dayUse, $date, 3)->refusalDate?->toDateString())->toBe('2026-11-02')
        ->and($service->quoteDayUse($roomType, $dayUse, $date, 1)->refusal)->toBe(RateQuote::REFUSAL_HOURS_NOT_SOLD)
        ->and($service->quoteDayUse($roomType, $dayUse, $date, 7)->refusal)->toBe(RateQuote::REFUSAL_HOURS_NOT_SOLD)
        ->and($service->quoteDayUse($roomType, $dayUse, $date->addDay(), 4)->refusal)->toBe(RateQuote::REFUSAL_RESTRICTED)
        ->and($service->quoteDayUse($roomType, $dayUse, $date->addDay(), 4, ignoreStopSell: true)->isRefused())->toBeFalse()
        ->and($service->quoteDayUse($roomType, $basic, $date, 4)->refusal)->toBe(RateQuote::REFUSAL_PLAN_NOT_DAY_USE)
        ->and(runQuote($dayUse, $roomType)->refusal)->toBe(RateQuote::REFUSAL_PLAN_NOT_NIGHTLY);
});

test('missing middle night, archived plan, unlinked or foreign room type, and complimentary plan exception behave accurately', function () {
    [$property, $plan, $roomType] = quoteFixture();
    addNightRate($plan, $roomType, '2026-11-02', '200.00');
    addNightRate($plan, $roomType, '2026-11-04', '200.00');

    // Missing middle night (2026-11-03) reports exact date.
    $missingMiddle = runQuote($plan, $roomType, arrival: '2026-11-02', departure: '2026-11-05');
    expect($missingMiddle->refusal)->toBe(RateQuote::REFUSAL_RATE_MISSING)
        ->and($missingMiddle->refusalDate?->toDateString())->toBe('2026-11-03');

    // Unlinked room type and foreign property room type.
    $unlinked = RoomType::factory()->for($property)->create();
    $foreignRoom = RoomType::factory()->create();
    expect(runQuote($plan, $unlinked)->refusal)->toBe(RateQuote::REFUSAL_ROOM_TYPE_NOT_SOLD)
        ->and(runQuote($plan, $foreignRoom)->refusal)->toBe(RateQuote::REFUSAL_ROOM_TYPE_NOT_SOLD);

    // Archived plan.
    $plan->update(['archived_at' => now()]);
    expect(runQuote($plan, $roomType)->refusal)->toBe(RateQuote::REFUSAL_PLAN_ARCHIVED);

    // Complimentary plan: missing night prices at 0.00, explicit rate still applies.
    [, $comp, $compRoom] = quoteFixture(['is_complimentary' => true]);
    addNightRate($comp, $compRoom, '2026-11-03', '50.00');
    $compQuote = runQuote($comp, $compRoom, arrival: '2026-11-02', departure: '2026-11-04');

    expect($compQuote->isRefused())->toBeFalse()
        ->and(array_map(fn ($n) => (string) $n->net()->getAmount(), $compQuote->nights))->toBe(['0.00', '50.00'])
        ->and((string) $compQuote->total->getAmount())->toBe('50.00');
});

test('restrictions check exact dates including checkout-only stop-sell off-by-one guard and arrival weekdays', function () {
    [$property, $plan, $roomType] = quoteFixture();
    // 2026-10-05 is Monday, 2026-10-06 is Tuesday, 2026-10-07 is Wednesday.
    $plan->arrivalWeekdays()->create(['weekday' => Weekday::Friday]);
    addNightRate($plan, $roomType, '2026-10-05', '150.00', ['min_stay' => 3, 'max_stay' => 5, 'closed_to_arrival' => true]);
    addNightRate($plan, $roomType, '2026-10-06', '150.00', ['stop_sell' => true]);
    addNightRate($plan, $roomType, '2026-10-07', '150.00', ['closed_to_departure' => true]);

    $check = app(RestrictionCheck::class);

    expect($check->violations($property->id, $plan->id, $roomType->id, Date::parse('2026-10-05'), Date::parse('2026-10-07')))->toBe([
        'Not for sale on 06 Oct 2026.',
        'Arrival on Monday is not allowed. Allowed days: Friday.',
        'Closed to arrival on 05 Oct 2026.',
        'Min stay 3 nights.',
        'Closed to departure on 07 Oct 2026.',
    ])
        ->and($check->violations($property->id, $plan->id, $roomType->id, Date::parse('2026-10-05'), Date::parse('2026-10-12')))->toContain('Max stay 5 nights.');

    [$otherProperty, , $otherRoom] = quoteFixture();
    expect($check->violations($otherProperty->id, $plan->id, $otherRoom->id, Date::parse('2026-10-05'), Date::parse('2026-10-07')))->toBe([]);

    // Checkout-only stop-sell fixture: stop_sell on checkout date (2026-10-22) must NOT block a 2026-10-20..2026-10-22 stay!
    $plan->arrivalWeekdays()->delete();
    addNightRate($plan, $roomType, '2026-10-20', '150.00');
    addNightRate($plan, $roomType, '2026-10-21', '150.00');
    addNightRate($plan, $roomType, '2026-10-22', '150.00', ['stop_sell' => true]);

    expect($check->violations($property->id, $plan->id, $roomType->id, Date::parse('2026-10-20'), Date::parse('2026-10-22')))->toBe([])
        ->and($check->dayUseViolations($property->id, $plan->id, $roomType->id, Date::parse('2026-10-22')))->toBe(['Not for sale on 22 Oct 2026.'])
        ->and($check->dayUseViolations($property->id, $plan->id, $roomType->id, Date::parse('2026-10-21')))->toBe([]);
});
