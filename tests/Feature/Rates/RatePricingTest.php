<?php

declare(strict_types=1);

use App\Actions\Property\SaveAgeGroups;
use App\Actions\Rates\ExtendRates;
use App\Actions\Rates\SaveRatePlanChildPrices;
use App\Actions\Rates\SaveRates;
use App\Data\Rates\RateRestrictionsData;
use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RateHourPrice;
use App\Models\Rates\RateOccupancyPrice;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Rates\RatesEndingCheck;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

/** @return array{0: User, 1: Property, 2: RatePlan, 3: RoomType} */
function ratePricingSetup(): array
{
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $plan = RatePlan::factory()->for($property)->create(['name' => 'Basic']);
    $roomType = RoomType::factory()->for($property)->create(['max_adults' => 4]);
    $plan->roomTypes()->attach($roomType);

    return [$owner, $property, $plan, $roomType];
}

/** @return array<string, mixed> */
function ratePayload(RoomType $roomType, array $overrides = []): array
{
    $days = array_map(static fn (int $weekday): array => [
        'weekday' => $weekday,
        'amount' => in_array($weekday, [5, 6], true) ? '250.00' : '180',
        'occupancy' => [],
    ], range(1, 7));

    return array_merge([
        'from' => '2026-10-05',
        'to' => '2026-10-11',
        'room_types' => [['room_type_id' => $roomType->id, 'days' => $days]],
    ], $overrides);
}

test('explicit zero, absent price, and restriction-only dates are stored distinctly', function () {
    [$owner, $property, $plan, $roomType] = ratePricingSetup();

    // 1. Explicit zero on Monday (2026-10-05), absent price on Tuesday (2026-10-06), regular price on Wednesday (2026-10-07).
    $this->actingAs($owner)
        ->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), [
            'from' => '2026-10-05',
            'to' => '2026-10-07',
            'room_types' => [[
                'room_type_id' => $roomType->id,
                'days' => [
                    ['weekday' => 1, 'amount' => '0', 'occupancy' => []],
                    ['weekday' => 2, 'amount' => '', 'occupancy' => []],
                    ['weekday' => 3, 'amount' => '180.50', 'occupancy' => []],
                ],
            ]],
        ])
        ->assertSessionHasNoErrors();

    $rates = Rate::query()->where('property_id', $property->id)->orderBy('date')->get()->keyBy(fn (Rate $r) => $r->date->toDateString());

    expect($rates->keys()->all())->toBe(['2026-10-05', '2026-10-07'])
        ->and($rates['2026-10-05']->amount)->toBe('0.00')
        ->and($rates['2026-10-07']->amount)->toBe('180.50');

    // 2. Restriction-only save creates Tuesday with amount = null and leaves Monday/Wednesday amounts intact.
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), [
        'from' => '2026-10-05',
        'to' => '2026-10-07',
        'room_types' => [['room_type_id' => $roomType->id, 'days' => []]],
        'restrictions' => ['min_stay' => 2, 'stop_sell' => true],
    ])->assertSessionHasNoErrors();

    $rates = Rate::query()->where('property_id', $property->id)->orderBy('date')->get()->keyBy(fn (Rate $r) => $r->date->toDateString());

    expect($rates)->toHaveCount(3)
        ->and($rates['2026-10-05']->amount)->toBe('0.00')
        ->and($rates['2026-10-05']->stop_sell)->toBeTrue()
        ->and($rates['2026-10-06']->amount)->toBeNull()
        ->and($rates['2026-10-06']->min_stay)->toBe(2)
        ->and($rates['2026-10-06']->stop_sell)->toBeTrue()
        ->and($rates['2026-10-07']->amount)->toBe('180.50');
});

test('repeated and overlapping saves upsert without duplicates and replace occupancy prices atomically', function () {
    [$owner, $property, $plan, $roomType] = ratePricingSetup();

    $first = ratePayload($roomType, ['from' => '2026-10-05', 'to' => '2026-10-08']);
    $first['room_types'][0]['days'][0]['occupancy'] = [
        ['adults' => 1, 'amount' => '120'],
        ['adults' => 2, 'amount' => '160.25'],
    ];

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), $first)
        ->assertSessionHasNoErrors();

    // Replay same range + overlapping tail (2026-10-07..2026-10-10) with new occupancy and restrictions.
    $overlap = ratePayload($roomType, [
        'from' => '2026-10-05',
        'to' => '2026-10-10',
        'restrictions' => ['closed_to_arrival' => true, 'min_stay' => 2],
    ]);
    $overlap['room_types'][0]['days'][0]['amount'] = '195.00';
    $overlap['room_types'][0]['days'][0]['occupancy'] = [['adults' => 3, 'amount' => '240.5']];

    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), $overlap)
        ->assertSessionHasNoErrors();

    $monday = Rate::query()->where('property_id', $property->id)->whereDate('date', '2026-10-05')->sole();

    expect(Rate::query()->where('property_id', $property->id)->count())->toBe(6)
        ->and($monday->amount)->toBe('195.00')
        ->and($monday->closed_to_arrival)->toBeTrue()
        ->and($monday->min_stay)->toBe(2)
        ->and($monday->occupancyPrices()->get()->map(fn ($p) => [$p->adults, $p->amount])->all())->toBe([[3, '240.50']]);

    // Clearing min_stay via null leaves other restrictions untouched.
    app(SaveRates::class)(
        $owner,
        $plan,
        '2026-10-05',
        '2026-10-05',
        [['room_type_id' => $roomType->id, 'days' => []]],
        new RateRestrictionsData(minStay: null),
    );

    expect($monday->refresh()->min_stay)->toBeNull()
        ->and($monday->closed_to_arrival)->toBeTrue();
});

test('invalid room types, occupancy values, min/max stay, and merged stay conflicts are refused', function () {
    [$owner, $property, $plan, $roomType] = ratePricingSetup();
    $unlinked = RoomType::factory()->for($property)->create();
    $foreignRoom = RoomType::factory()->create();

    // Unlinked room type.
    $this->actingAs($owner)
        ->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), ratePayload($unlinked))
        ->assertSessionHasErrors('room_types.0.room_type_id');

    // Foreign room type.
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), ratePayload($foreignRoom))
        ->assertSessionHasErrors('room_types.0.room_type_id');

    // Occupancy above room max_adults and duplicate adult counts.
    $tooManyAdults = ratePayload($roomType, ['to' => '2026-10-05']);
    $tooManyAdults['room_types'][0]['days'][0]['occupancy'] = [['adults' => 5, 'amount' => '100']];
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), $tooManyAdults)
        ->assertSessionHasErrors('room_types.0.days.0.occupancy.0.adults');

    $duplicateAdults = ratePayload($roomType, ['to' => '2026-10-05']);
    $duplicateAdults['room_types'][0]['days'][0]['occupancy'] = [
        ['adults' => 2, 'amount' => '100'],
        ['adults' => 2, 'amount' => '110'],
    ];
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), $duplicateAdults)
        ->assertSessionHasErrors('room_types.0.days.0.occupancy.1.adults');

    // Direct max_stay < min_stay.
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), ratePayload($roomType, [
        'restrictions' => ['min_stay' => 4, 'max_stay' => 2],
    ]))->assertSessionHasErrors('restrictions.max_stay');

    // Merged min_stay > existing max_stay refuses atomically.
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create([
        'date' => '2026-10-05',
        'amount' => '100.00',
        'max_stay' => 2,
    ]);

    expect(fn () => app(SaveRates::class)(
        $owner,
        $plan,
        '2026-10-05',
        '2026-10-05',
        [['room_type_id' => $roomType->id, 'days' => [1 => ['amount' => '150', 'occupancy' => []]]]],
        new RateRestrictionsData(minStay: 4),
    ))->toThrow(ActionRefused::class);

    expect(Rate::query()->where('property_id', $property->id)->sole()->amount)->toBe('100.00')
        ->and(Rate::query()->where('property_id', $property->id)->sole()->min_stay)->toBeNull();
});

test('day use hour prices save, replace inside plan range while keeping outside hours, and allow stop sell only', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $dayUse = RatePlan::factory()->for($property)->dayUse(2, 4)->create(['name' => 'Day Use']);
    $roomType = RoomType::factory()->for($property)->create();
    $dayUse->roomTypes()->attach($roomType);

    $makeInput = static fn (array $hours, array $overrides = []): array => array_merge([
        'from' => '2026-10-05',
        'to' => '2026-10-07',
        'room_types' => [[
            'room_type_id' => $roomType->id,
            'days' => array_map(static fn (int $w): array => ['weekday' => $w, 'hours' => $hours], range(1, 7)),
        ]],
    ], $overrides);

    // Save 2h, 3h, 4h with stop_sell = true.
    $this->actingAs($owner)
        ->put(route('settings.rate-plans.pricing.update', [$property->code, $dayUse->id]), $makeInput([
            ['hours' => 2, 'amount' => '60'],
            ['hours' => 3, 'amount' => '80.50'],
            ['hours' => 4, 'amount' => '100.00'],
        ], ['restrictions' => ['stop_sell' => true]]))
        ->assertSessionHasNoErrors();

    $rate = Rate::query()->where('rate_plan_id', $dayUse->id)->whereDate('date', '2026-10-06')->sole();
    expect($rate->amount)->toBeNull()
        ->and($rate->stop_sell)->toBeTrue()
        ->and($rate->hourPrices()->orderBy('hours')->pluck('amount', 'hours')->all())->toBe([2 => '60.00', 3 => '80.50', 4 => '100.00']);

    // Add an outside-range hour price (e.g. from before min/max hours shrank).
    $rate->hourPrices()->create(['hours' => 8, 'amount' => '200.00']);

    // Re-saving inside range replaces 2..4 (clearing 3h) while preserving 8h!
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $dayUse->id]), $makeInput([
        ['hours' => 2, 'amount' => '70'],
        ['hours' => 4, 'amount' => '110'],
    ]))->assertSessionHasNoErrors();

    expect($rate->hourPrices()->orderBy('hours')->pluck('amount', 'hours')->all())->toBe([
        2 => '70.00',
        4 => '110.00',
        8 => '200.00',
    ]);

    // Refuses hour outside range, repeated hour, amount, and non-stop-sell restrictions.
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $dayUse->id]), $makeInput([['hours' => 5, 'amount' => '120']]))
        ->assertSessionHasErrors('room_types.0.days.0.hours.0.hours');
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $dayUse->id]), $makeInput([['hours' => 2, 'amount' => '60'], ['hours' => 2, 'amount' => '70']]))
        ->assertSessionHasErrors('room_types.0.days.0.hours.1.hours');
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $dayUse->id]), $makeInput([['hours' => 2, 'amount' => '60']], ['restrictions' => ['min_stay' => 2]]))
        ->assertSessionHasErrors('restrictions.min_stay');
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $dayUse->id]), $makeInput([['hours' => 2, 'amount' => '60']], ['restrictions' => ['closed_to_arrival' => true]]))
        ->assertSessionHasErrors('restrictions.closed_to_arrival');
});

test('per-guest child prices prefill on creation, validate age groups, clear review flag, and react to age group changes', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    [$infant, $child] = $property->ageGroups()->get()->values();

    // Creating a PerGuest plan prefills youngest Free, others 50%.
    $this->actingAs($owner)
        ->post(route('settings.rate-plans.store', $property->code), [
            'name' => 'Full Board',
            'pricing_basis' => 'per_guest',
        ])
        ->assertSessionHasNoErrors();

    $plan = RatePlan::query()->where('property_id', $property->id)->where('name', 'Full Board')->sole();
    $initial = $plan->childPrices()->with('ageGroup')->get()->sortBy('ageGroup.min_age')->values();

    expect($initial->map(fn ($r) => [$r->ageGroup->label, $r->pricing, $r->value])->all())->toBe([
        [$infant->label, AgeBandPricing::Free, null],
        [$child->label, AgeBandPricing::Percent, '50.00'],
    ]);

    // Adding a new age group creates a Free child price and sets needs_child_price_review.
    app(SaveAgeGroups::class)($property, $owner, [
        ['id' => $infant->id, 'label' => $infant->label, 'max_age' => $infant->max_age],
        ['id' => $child->id, 'label' => $child->label, 'max_age' => $child->max_age],
        ['id' => null, 'label' => 'Teen', 'max_age' => 15],
    ]);

    $teen = $property->ageGroups()->where('label', 'Teen')->sole();
    expect($plan->refresh()->needs_child_price_review)->toBeTrue()
        ->and($plan->childPrices()->where('property_age_group_id', $teen->id)->sole()->pricing)->toBe(AgeBandPricing::Free);

    // Saving child prices updates values and clears needs_child_price_review.
    $this->put(route('settings.rate-plans.child-prices.update', [$property->code, $plan->id]), [
        'prices' => [
            ['age_group_id' => $infant->id, 'pricing' => 'free', 'value' => null],
            ['age_group_id' => $child->id, 'pricing' => 'fixed', 'value' => '45.5'],
            ['age_group_id' => $teen->id, 'pricing' => 'percent', 'value' => '75'],
        ],
    ])->assertSessionHasNoErrors();

    expect($plan->refresh()->needs_child_price_review)->toBeFalse()
        ->and($plan->childPrices()->where('property_age_group_id', $child->id)->sole()->value)->toBe('45.50')
        ->and($plan->childPrices()->where('property_age_group_id', $teen->id)->sole()->value)->toBe('75.00');

    // Foreign age group is refused.
    $otherProperty = PropertyTestHelper::createProperty();
    $foreignGroup = $otherProperty->ageGroups()->firstOrFail();

    $this->put(route('settings.rate-plans.child-prices.update', [$property->code, $plan->id]), [
        'prices' => [
            ['age_group_id' => $infant->id, 'pricing' => 'free', 'value' => null],
            ['age_group_id' => $child->id, 'pricing' => 'free', 'value' => null],
            ['age_group_id' => $foreignGroup->id, 'pricing' => 'free', 'value' => null],
        ],
    ])->assertSessionHasErrors('prices');

    // PerRoom plan has no child prices tab (404) and refuses direct Action save.
    $perRoom = RatePlan::factory()->for($property)->create();
    $this->get(route('settings.rate-plans.child-prices.edit', [$property->code, $perRoom->id]))->assertNotFound();
    expect(fn () => app(SaveRatePlanChildPrices::class)($owner, $perRoom, []))->toThrow(ActionRefused::class);
});

test('extending rates copies last 7 priced days forward 12 months and RatesEndingCheck tracks pricedUntil', function () {
    [$owner, $property, $plan, $roomType] = ratePricingSetup();
    $monday = Date::parse('2026-10-05');

    for ($i = 0; $i < 7; $i++) {
        $rate = Rate::factory()->forPlanAndRoom($plan, $roomType)->stopSell()->create([
            'date' => $monday->addDays($i)->toDateString(),
            'amount' => (100 + $i).'.00',
            'min_stay' => 2,
        ]);
        RateOccupancyPrice::factory()->create(['rate_id' => $rate->id, 'adults' => 1, 'amount' => (90 + $i).'.00']);
    }

    $written = app(ExtendRates::class)($owner, $plan, Date::parse('2026-10-01'));
    $firstExtended = Rate::query()->where('property_id', $property->id)->whereDate('date', '2026-10-12')->sole();

    expect($written)->toBe(365)
        ->and($firstExtended->amount)->toBe('100.00')
        ->and($firstExtended->min_stay)->toBe(2)
        ->and($firstExtended->stop_sell)->toBeFalse()
        ->and($firstExtended->occupancyPrices()->sole()->amount)->toBe('90.00')
        ->and(Activity::query()->where('event', 'rates.extended')->count())->toBe(1);

    $check = app(RatesEndingCheck::class);
    expect($check->pricedUntil($plan)[$roomType->id])->toBe('2027-10-11')
        ->and($check->isEnding('2027-10-11', Date::parse('2026-10-01')))->toBeFalse()
        ->and($check->isEnding('2026-11-29', Date::parse('2026-10-01')))->toBeTrue();
});

test('pricing and child-price routes enforce permissions, property scope, and malformed input hygiene', function () {
    [$owner, $property, $plan, $roomType] = ratePricingSetup();
    $perGuest = RatePlan::factory()->for($property)->perGuest()->create();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    [, , $otherPlan] = ratePricingSetup();

    // Missing permission -> 403.
    $this->actingAs($frontDesk)->get(route('settings.rate-plans.pricing.edit', [$property->code, $plan->id]))->assertForbidden();
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), ratePayload($roomType))->assertForbidden();
    $this->post(route('settings.rate-plans.pricing.extend', [$property->code, $plan->id]))->assertForbidden();
    $this->get(route('settings.rate-plans.child-prices.edit', [$property->code, $perGuest->id]))->assertForbidden();
    $this->put(route('settings.rate-plans.child-prices.update', [$property->code, $perGuest->id]), ['prices' => []])->assertForbidden();

    // Another property's plan -> 404.
    $this->actingAs($owner)->get(route('settings.rate-plans.pricing.edit', [$property->code, $otherPlan->id]))->assertNotFound();
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $otherPlan->id]), ratePayload($roomType))->assertNotFound();
    $this->post(route('settings.rate-plans.pricing.extend', [$property->code, $otherPlan->id]))->assertNotFound();
    $this->get(route('settings.rate-plans.child-prices.edit', [$property->code, $otherPlan->id]))->assertNotFound();

    // Oversized IDs, arrays in fields, and 1e99999999 amounts -> field errors, never 500.
    $this->put(route('settings.rate-plans.pricing.update', [$property->code, $plan->id]), [
        'from' => ['2026-10-05'],
        'to' => '2026-10-06',
        'room_types' => [[
            'room_type_id' => '99999999999999999999',
            'days' => [['weekday' => 1, 'amount' => '1e99999999', 'occupancy' => []]],
        ]],
    ])->assertSessionHasErrors(['from', 'room_types.0.room_type_id', 'room_types.0.days.0.amount']);

    $this->put(route('settings.rate-plans.child-prices.update', [$property->code, $perGuest->id]), [
        'prices' => [
            ['age_group_id' => '99999999999999999999', 'pricing' => 'fixed', 'value' => '1e99999999'],
        ],
    ])->assertSessionHasErrors(['prices.0.age_group_id', 'prices.0.value']);

    // Database constraints reject negative amounts, bad hours, bad stay bounds, and bad child pricing.
    expect(fn () => DB::transaction(fn () => Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['amount' => '-1.00'])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['min_stay' => 5, 'max_stay' => 2])))
        ->toThrow(QueryException::class);
    $rate = Rate::factory()->forPlanAndRoom($plan, $roomType)->create();
    expect(fn () => DB::transaction(fn () => RateHourPrice::factory()->create(['rate_id' => $rate->id, 'hours' => 25])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('rate_plan_child_prices')->insert([
        'rate_plan_id' => $perGuest->id,
        'property_age_group_id' => $property->ageGroups()->firstOrFail()->id,
        'pricing' => 'percent',
        'value' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(QueryException::class);
});
