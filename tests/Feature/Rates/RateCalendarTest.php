<?php

declare(strict_types=1);

use App\Actions\Rates\SaveBulkRates;
use App\Actions\Rates\SaveRateCalendarChanges;
use App\Data\Rates\RateRestrictionsData;
use App\Enums\Rates\RateDerivation;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Events\Rates\RatesChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rates\PackagePrice;
use App\Models\Rates\Rate;
use App\Models\Rates\RateHourPrice;
use App\Models\Rates\RateOccupancyPrice;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanInclusion;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

/** @return array{0: User, 1: Property, 2: RatePlan, 3: RoomType} */
function calendarFixture(): array
{
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $plan = RatePlan::factory()->for($property)->create(['name' => 'Basic']);
    $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe', 'max_adults' => 4]);
    $plan->roomTypes()->attach($roomType);

    return [$owner, $property, $plan, $roomType];
}

test('calendar shows active linked pairs, restriction-only cells, derived prices with child restrictions, and day-use lowest hour price', function () {
    [$owner, $property, $parent, $roomType] = calendarFixture();

    $derived = RatePlan::factory()->for($property)->derivedFrom($parent, RateDerivation::Percent, '-10.00')->create(['name' => 'Member', 'position' => 2]);
    $derived->roomTypes()->attach($roomType);

    $dayUse = RatePlan::factory()->for($property)->dayUse(2, 4)->create(['name' => 'Day Use', 'position' => 3]);
    $dayUse->roomTypes()->attach($roomType);

    // Excluded: archived plan, archived room type, unlinked room type, foreign property rate.
    $archivedPlan = RatePlan::factory()->for($property)->archived()->create(['name' => 'Old']);
    $archivedPlan->roomTypes()->attach($roomType);
    $archivedRoom = RoomType::factory()->for($property)->archived()->create(['name' => 'Gone']);
    $parent->roomTypes()->attach($archivedRoom);
    RoomType::factory()->for($property)->create(['name' => 'Unlinked']);
    Rate::factory()->create(['date' => '2026-10-05', 'amount' => '999.00']);

    Room::factory()->for($property)->for($roomType)->create();
    $included = RatePlanInclusion::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $parent->id]);
    RatePlanInclusion::factory()->create();

    // Parent rates (including occupancy prices).
    $r1 = Rate::factory()->forPlanAndRoom($parent, $roomType)->create(['date' => '2026-10-05', 'amount' => '200.00']);
    RateOccupancyPrice::factory()->for($r1)->create(['adults' => 2, 'amount' => '220.00']);
    Rate::factory()->forPlanAndRoom($parent, $roomType)->create(['date' => '2026-10-06', 'amount' => '300.00']);
    // Restriction-only cell on parent.
    Rate::factory()->forPlanAndRoom($parent, $roomType)->restrictionOnly()->create(['date' => '2026-10-07', 'min_stay' => 2]);

    // Child own restrictions on 2026-10-06 (has parent price) and 2026-10-07 (restriction-only).
    Rate::factory()->forPlanAndRoom($derived, $roomType)->restrictionOnly()->create(['date' => '2026-10-06', 'closed_to_arrival' => true]);
    Rate::factory()->forPlanAndRoom($derived, $roomType)->restrictionOnly()->create(['date' => '2026-10-07', 'stop_sell' => true]);

    // Day use hour prices.
    $duRate = Rate::factory()->forPlanAndRoom($dayUse, $roomType)->restrictionOnly()->create(['date' => '2026-10-05']);
    RateHourPrice::factory()->create(['rate_id' => $duRate->id, 'hours' => 4, 'amount' => '100.00']);
    RateHourPrice::factory()->create(['rate_id' => $duRate->id, 'hours' => 2, 'amount' => '40.00']);

    $this->actingAs($owner)
        ->get(route('rates.calendar', [$property->code, 'from' => '2026-10-05', 'to' => '2026-10-07']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rates/calendar')
            ->has('calendar.dates', 3)
            ->has('calendar.inventory.all', 3)
            ->where('calendar.inventory.all.2026-10-07.units', 1)
            ->where("calendar.inventory.{$roomType->id}.2026-10-05.open", 1)
            ->has('calendar.inclusions', 1)
            ->where("calendar.inclusions.{$parent->id}.0.name", $included->chargeItem->name)
            ->missing("calendar.inclusions.{$parent->id}.0.allocated_amount")
            ->has('calendar.roomTypes', 1)
            ->where('calendar.roomTypes.0.name', 'Deluxe')
            ->has('calendar.roomTypes.0.plans', 3)
            // Parent plan: 2 priced + 1 restriction-only.
            ->where('calendar.roomTypes.0.plans.0.cells.0.amount', '200.00')
            ->where('calendar.roomTypes.0.plans.0.cells.0.occupancy', [['adults' => 2, 'amount' => '220.00']])
            ->where('calendar.roomTypes.0.plans.0.cells.2.amount', null)
            ->where('calendar.roomTypes.0.plans.0.cells.2.minStay', 2)
            // Derived plan: parent prices (-10%) + child restrictions.
            ->where('calendar.roomTypes.0.plans.1.derived', true)
            ->where('calendar.roomTypes.0.plans.1.cells.0.amount', '180.00')
            ->where('calendar.roomTypes.0.plans.1.cells.1.amount', '270.00')
            ->where('calendar.roomTypes.0.plans.1.cells.1.closedToArrival', true)
            ->where('calendar.roomTypes.0.plans.1.cells.2.amount', null)
            ->where('calendar.roomTypes.0.plans.1.cells.2.stopSell', true)
            // Day use plan: lowest hour price.
            ->where('calendar.roomTypes.0.plans.2.cells.0.amount', '40.00')
            ->where('calendar.roomTypes.0.plans.2.cells.0.hours', [
                ['hours' => 2, 'amount' => '40.00'],
                ['hours' => 4, 'amount' => '100.00'],
            ]));
});

test('calendar range defaults to 14 days, caps at 62 days, and rejects invalid ranges', function () {
    [$owner, $property] = calendarFixture();

    $this->actingAs($owner)
        ->get(route('rates.calendar', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('calendar.dates', 14));

    $this->get(route('rates.calendar', [$property->code, 'from' => '2026-10-01', 'to' => '2026-12-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('calendar.dates', 62));

    $this->get(route('rates.calendar', [$property->code, 'from' => '2026-10-01', 'to' => '2026-12-02']))
        ->assertSessionHasErrors('to');

    $this->get(route('rates.calendar', [$property->code, 'from' => '2026-10-10', 'to' => '2026-10-09']))
        ->assertSessionHasErrors('to');
});

test('both calendar pages validate an unreadable end date', function () {
    [$owner, $property, $plan] = calendarFixture();
    $range = ['from' => '2026-10-01', 'to' => 'abc'];
    $this->actingAs($owner);
    foreach ([
        route('rates.calendar', [$property->code, ...$range]),
        route('settings.rate-plans.saved-prices.show', [$property->code, $plan, ...$range]),
    ] as $url) {
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('to');
    }
});

test('calendar validates duplicate adult counts within each cell before writing the batch', function () {
    [$owner, $property, $plan, $room] = calendarFixture();
    $cell = ['room_type_id' => $room->id, 'rate_plan_id' => $plan->id, 'amount' => '100', 'occupancy' => [['adults' => 2, 'amount' => '120']]];
    $changes = [['date' => '2026-10-05', ...$cell], ['date' => '2026-10-06', ...$cell]];
    $changes[1]['occupancy'][] = ['adults' => 2, 'amount' => '130'];
    $this->actingAs($owner)->putJson(route('rates.calendar.changes', $property->code), ['changes' => $changes])
        ->assertUnprocessable()->assertJsonValidationErrors('changes.1.occupancy.1.adults')
        ->assertJsonMissingValidationErrors('changes.0.occupancy.0.adults');
    expect($plan->rates()->count())->toBe(0);
});

test('calendar changes distinguish omitted, explicit clear, and explicit zero, refuse derived price writes, and roll back atomically without emitting RatesChanged', function () {
    [$owner, $property, $parent, $roomType] = calendarFixture();
    $derived = RatePlan::factory()->for($property)->derivedFrom($parent, RateDerivation::Percent, '-10.00')->create(['name' => 'Member']);
    $derived->roomTypes()->attach($roomType);

    // Seed initial row on 2026-10-05 with amount 150, min_stay 3, stop_sell true.
    Rate::factory()->forPlanAndRoom($parent, $roomType)->create([
        'date' => '2026-10-05',
        'amount' => '150.00',
        'min_stay' => 3,
        'max_stay' => 5,
        'stop_sell' => true,
    ]);

    // 1. Omitted amount & omitted stop_sell stay untouched; explicit min_stay=null clears min_stay; explicit amount='0' on next day saves '0.00'.
    Event::fake([RatesChanged::class]);

    $this->actingAs($owner)
        ->put(route('rates.calendar.changes', $property->code), [
            'changes' => [
                [
                    'rate_plan_id' => $parent->id,
                    'room_type_id' => $roomType->id,
                    'date' => '2026-10-05',
                    'restrictions' => ['min_stay' => null],
                ],
                [
                    'rate_plan_id' => $parent->id,
                    'room_type_id' => $roomType->id,
                    'date' => '2026-10-06',
                    'amount' => '0',
                    'occupancy' => [],
                    'restrictions' => ['closed_to_arrival' => true],
                ],
                [
                    'rate_plan_id' => $derived->id,
                    'room_type_id' => $roomType->id,
                    'date' => '2026-10-06',
                    'restrictions' => ['stop_sell' => true],
                ],
            ],
        ])
        ->assertSessionHasNoErrors();

    $oct5 = Rate::query()->where('rate_plan_id', $parent->id)->whereDate('date', '2026-10-05')->sole();
    $oct6 = Rate::query()->where('rate_plan_id', $parent->id)->whereDate('date', '2026-10-06')->sole();
    $derivedOct6 = Rate::query()->where('rate_plan_id', $derived->id)->whereDate('date', '2026-10-06')->sole();

    expect($oct5->amount)->toBe('150.00')
        ->and($oct5->min_stay)->toBeNull()
        ->and($oct5->max_stay)->toBe(5)
        ->and($oct5->stop_sell)->toBeTrue()
        ->and($oct6->amount)->toBe('0.00')
        ->and($oct6->closed_to_arrival)->toBeTrue()
        ->and($derivedOct6->amount)->toBeNull()
        ->and($derivedOct6->stop_sell)->toBeTrue();

    Event::assertDispatched(RatesChanged::class, 3);

    // 2. Direct price write to derived plan is refused at request level.
    $this->put(route('rates.calendar.changes', $property->code), [
        'changes' => [[
            'rate_plan_id' => $derived->id,
            'room_type_id' => $roomType->id,
            'date' => '2026-10-06',
            'amount' => '100.00',
            'restrictions' => [],
        ]],
    ])->assertSessionHasErrors('changes.0.amount');

    // 3. Invalid second cell inside SaveRateCalendarChanges rolls back the FIRST cell too AND emits NO RatesChanged!
    Event::fake([RatesChanged::class]);

    expect(fn () => app(SaveRateCalendarChanges::class)($owner, $property, [
        [
            'rate_plan_id' => $parent->id,
            'room_type_id' => $roomType->id,
            'date' => '2026-10-05',
            'amount' => '999.00',
            'occupancy' => [],
            'restrictions' => new RateRestrictionsData,
        ],
        [
            'rate_plan_id' => $derived->id,
            'room_type_id' => $roomType->id,
            'date' => '2026-10-05',
            'amount' => '50.00', // Invalid: derived plan cannot take price!
            'occupancy' => [],
            'restrictions' => new RateRestrictionsData,
        ],
    ]))->toThrow(ActionRefused::class);

    expect($oct5->refresh()->amount)->toBe('150.00');
    Event::assertNotDispatched(RatesChanged::class);
});

test('bulk save handles mixed edits, replays, overlapping saves, and rolls back atomically with no RatesChanged on error', function () {
    [$owner, $property, $planA, $roomA] = calendarFixture();
    $roomB = RoomType::factory()->for($property)->create(['name' => 'Suite', 'max_adults' => 4]);
    $planA->roomTypes()->attach($roomB);
    $planB = RatePlan::factory()->for($property)->create(['name' => 'Breakfast']);
    $planB->roomTypes()->attach([$roomA->id, $roomB->id]);

    $payload = [
        'from' => '2026-10-05',
        'to' => '2026-10-07',
        'plans' => [
            [
                'rate_plan_id' => $planA->id,
                'room_types' => [
                    ['room_type_id' => $roomA->id, 'days' => [['weekday' => 1, 'amount' => '200', 'occupancy' => []], ['weekday' => 2, 'amount' => '210', 'occupancy' => []], ['weekday' => 3, 'amount' => '220', 'occupancy' => []]]],
                    ['room_type_id' => $roomB->id, 'days' => [['weekday' => 1, 'amount' => '300', 'occupancy' => []]]],
                ],
            ],
            [
                'rate_plan_id' => $planB->id,
                'room_types' => [
                    ['room_type_id' => $roomA->id, 'days' => [['weekday' => 1, 'amount' => '250', 'occupancy' => []]]],
                ],
            ],
        ],
        'restrictions' => ['min_stay' => 2],
    ];

    Event::fake([RatesChanged::class]);

    // Initial mixed bulk save + replay same save -> zero duplicates.
    $this->actingAs($owner)->put(route('rates.calendar.bulk.save', $property->code), $payload)->assertRedirect();
    $this->put(route('rates.calendar.bulk.save', $property->code), $payload)->assertRedirect();

    expect(Rate::query()->where('property_id', $property->id)->count())->toBe(9); // 3 dates * 3 plan-room pairs
    Event::assertDispatched(RatesChanged::class);

    // Overlapping save (2026-10-06..2026-10-08) updates 6-7 and creates 8.
    $overlap = $payload;
    $overlap['from'] = '2026-10-06';
    $overlap['to'] = '2026-10-08';
    $overlap['plans'][0]['room_types'][0]['days'] = [['weekday' => 2, 'amount' => '299', 'occupancy' => []], ['weekday' => 4, 'amount' => '310', 'occupancy' => []]];
    $this->put(route('rates.calendar.bulk.save', $property->code), $overlap)->assertRedirect();

    expect(Rate::query()->where('rate_plan_id', $planA->id)->where('room_type_id', $roomA->id)->whereDate('date', '2026-10-06')->sole()->amount)->toBe('299.00')
        ->and(Rate::query()->where('rate_plan_id', $planA->id)->where('room_type_id', $roomA->id)->whereDate('date', '2026-10-08')->sole()->amount)->toBe('310.00');

    // Invalid second plan in SaveBulkRates rolls back the first plan and emits NO RatesChanged!
    $planB->update(['archived_at' => now()]);
    Event::fake([RatesChanged::class]);

    expect(fn () => app(SaveBulkRates::class)(
        $owner,
        $property,
        '2026-10-05',
        '2026-10-05',
        [
            ['rate_plan_id' => $planA->id, 'room_types' => [['room_type_id' => $roomA->id, 'days' => [1 => ['amount' => '888', 'hours' => [], 'occupancy' => []]]]]],
            ['rate_plan_id' => $planB->id, 'room_types' => [['room_type_id' => $roomA->id, 'days' => [1 => ['amount' => '888', 'hours' => [], 'occupancy' => []]]]]],
        ],
        new RateRestrictionsData,
    ))->toThrow(ActionRefused::class);

    expect(Rate::query()->where('rate_plan_id', $planA->id)->where('room_type_id', $roomA->id)->whereDate('date', '2026-10-05')->sole()->amount)->toBe('200.00');
    Event::assertNotDispatched(RatesChanged::class);
});

test('calendar counts booked and blocked units once per room type across plans', function (): void {
    [$owner, $property, $plan, $type] = calendarFixture();
    $second = RatePlan::factory()->for($property)->create();
    $second->roomTypes()->attach($type);
    $rooms = Room::factory()->count(3)->for($property)->for($type)->create();
    $other = RoomType::factory()->for($property)->create();
    $plan->roomTypes()->attach($other);
    Room::factory()->for($property)->for($other)->create();
    RoomBlock::factory()->create([
        'property_id' => $property->id, 'room_id' => $rooms[0]->id,
        'starts_on' => '2026-11-02', 'ends_on' => '2026-11-03',
    ]);
    $unit = ReservationUnit::factory()->create([
        'property_id' => $property->id, 'room_type_id' => $type->id, 'rate_plan_id' => $plan->id,
        'reservation_id' => Reservation::factory()->create(['property_id' => $property->id])->id,
        'arrival_date' => '2026-11-02', 'departure_date' => '2026-11-03',
    ]);
    UnitNight::factory()->create([
        'reservation_unit_id' => $unit->id, 'date' => '2026-11-02', 'rate_plan_id' => $plan->id, 'room_id' => $rooms[1]->id,
    ]);
    $this->actingAs($owner)->get(route('rates.calendar', [$property->code, 'from' => '2026-11-02', 'to' => '2026-11-03']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.inventory.all.2026-11-02', ['sold' => 1, 'units' => 3, 'open' => 2, 'percent' => 33])
            ->where("calendar.inventory.{$type->id}.2026-11-02", ['sold' => 1, 'units' => 2, 'open' => 1, 'percent' => 50])
            ->where('calendar.inventory.all.2026-11-03.sold', 0));
});

test('calendar shows whole-stay package prices on covered arrival dates only', function () {
    [$owner,$property,,$room] = calendarFixture();
    $plan = RatePlan::factory()->for($property)->package()->create(['position' => 12]);
    $plan->roomTypes()->attach($room);
    PackagePrice::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $plan->id, 'room_type_id' => $room->id, 'arrival_from' => '2026-10-06', 'arrival_to' => '2026-10-07', 'amount' => '450.00']);
    $this->actingAs($owner)->get(route('rates.calendar', [$property->code, 'from' => '2026-10-05', 'to' => '2026-10-06']))->assertInertia(fn (Assert $page) => $page->has('calendar.roomTypes.0.plans.1.cells', 1)->where('calendar.roomTypes.0.plans.1.cells.0.date', '2026-10-06')->where('calendar.roomTypes.0.plans.1.cells.0.amount', '450.00'));
});

test('growing the date range, number of plans, and number of room types does not increase read query count', function () {
    [$owner, $property, $plan, $roomType] = calendarFixture();
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => '2026-10-05', 'amount' => '200.00']);
    $initialDerived = RatePlan::factory()->for($property)->derivedFrom($plan, RateDerivation::Percent, '-10.00')->create(['name' => 'Initial Derived']);
    $initialDerived->roomTypes()->attach($roomType);

    $countQueries = function (string $from, string $to) use ($owner, $property): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($owner)->get(route('rates.calendar', [$property->code, 'from' => $from, 'to' => $to]))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    // Warm up once, then measure small grid (14 days, 2 plans, 1 room type).
    $countQueries('2026-10-01', '2026-10-14');
    $smallCount = $countQueries('2026-10-01', '2026-10-14');

    // Grow to 62 days, 7 plans (including more derived plans), and 4 room types!
    $extraRooms = RoomType::factory()->count(3)->for($property)->create();
    $allRoomIds = [$roomType->id, ...$extraRooms->pluck('id')->all()];
    $plan->roomTypes()->sync($allRoomIds);
    $initialDerived->roomTypes()->sync($allRoomIds);

    foreach (range(1, 3) as $i) {
        $extraPlan = RatePlan::factory()->for($property)->create(['name' => 'Plan '.$i]);
        $extraPlan->roomTypes()->attach($allRoomIds);

        foreach ($extraRooms as $room) {
            Rate::factory()->forPlanAndRoom($extraPlan, $room)->create(['date' => '2026-10-05', 'amount' => '180.00']);
            Rate::factory()->forPlanAndRoom($extraPlan, $room)->create(['date' => '2026-11-15', 'amount' => '190.00']);
        }
    }

    foreach (range(1, 2) as $i) {
        $derived = RatePlan::factory()->for($property)->derivedFrom($plan, RateDerivation::Percent, '-15.00')->create(['name' => 'Derived '.$i]);
        $derived->roomTypes()->attach($allRoomIds);
    }

    $largeCount = $countQueries('2026-10-01', '2026-12-01');

    expect($largeCount)->toBe($smallCount);
});

test('bulk previews use the first saved weekday and never write prices', function () {
    [$owner,$property,$plan,$room] = calendarFixture();
    foreach (['2026-10-05' => '100.05', '2026-10-12' => '250.00'] as $date => $amount) {
        Rate::factory()->forPlanAndRoom($plan, $room)->create(compact('date', 'amount'));
    }
    $url = route('rates.calendar.bulk.preview', $property->code);
    $dates = ['from' => '2026-10-05', 'to' => '2026-10-12'];
    $key = $plan->id.'|'.$room->id;
    $this->actingAs($owner)->get(route('rates.calendar.bulk', [$property->code, 'plan' => $plan->id]))->assertRedirect(route('rates.calendar', [$property->code, 'bulk' => 1, 'plan' => $plan->id]));
    $this->postJson($url, $dates + ['mode' => 'percent', 'direction' => 'more', 'value' => '10'])->assertOk()->assertJsonPath("adjusted.$key.1", '110.06')->assertJsonPath("adjusted.$key.2", null);
    $this->postJson($url, $dates + ['mode' => 'amount', 'direction' => 'less', 'value' => '120'])->assertJsonPath("adjusted.$key.1", '0.00');
    $this->postJson($url, $dates + ['mode' => 'hours', 'start' => 2, 'end' => 4, 'first' => '50', 'unit' => 'amount', 'value' => '10', 'direction' => 'more', 'cap' => '65'])->assertJsonPath('hours.4', '65.00');
    $this->postJson($url, $dates + ['mode' => 'load'])->assertJsonPath("saved.$key.1", '100.05')->assertJsonPath('plans.0.id', $plan->id);
    $this->postJson($url, ['mode' => 'load', 'from' => '2026-01-01', 'to' => '2030-01-01'])->assertUnprocessable();
});

test('calendar and bulk routes enforce permissions, property scoping, and malformed input hygiene', function () {
    [$owner, $property, $plan, $roomType] = calendarFixture();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    [, $otherProperty, $otherPlan, $otherRoom] = calendarFixture();

    // Front desk can view calendar (canManage=false), cannot mutate.
    $this->actingAs($frontDesk)
        ->get(route('rates.calendar', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->put(route('rates.calendar.changes', $property->code), ['changes' => []])->assertForbidden();
    $this->post(route('rates.calendar.extend', [$property->code, $plan->id]))->assertForbidden();
    $this->get(route('rates.calendar.bulk', $property->code))->assertForbidden();
    $this->postJson(route('rates.calendar.bulk.preview', $property->code))->assertForbidden();
    $this->put(route('rates.calendar.bulk.save', $property->code), [])->assertForbidden();
    $this->put(route('rates.calendar.bulk.update', [$property->code, $plan->id]), [])->assertForbidden();

    // Role without rates.view -> 403.
    Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail()
        ->revokePermissionTo(PermissionEnum::RatesView->value);
    $this->actingAs($frontDesk)->get(route('rates.calendar', $property->code))->assertForbidden();

    // Another property -> 404.
    $this->actingAs($owner)->get(route('rates.calendar', $otherProperty->code))->assertNotFound();
    $this->getJson(route('rates.calendar.bulk', [$property->code, 'plan' => $otherPlan->id]))->assertUnprocessable();
    $this->postJson(route('rates.calendar.bulk.preview', $otherProperty->code))->assertNotFound();
    $this->post(route('rates.calendar.extend', [$property->code, $otherPlan->id]))->assertNotFound();
    $this->put(route('rates.calendar.bulk.update', [$property->code, $otherPlan->id]), [])->assertNotFound();
    $this->get(route('settings.rate-plans.saved-prices.show', [$property->code, $otherPlan->id]))->assertNotFound();

    // Malformed / oversized URL IDs -> 404.
    $this->post("/p/{$property->code}/rates/calendar/abc/extend")->assertNotFound();
    $this->post("/p/{$property->code}/rates/calendar/99999999999999999999/extend")->assertNotFound();

    // Oversized body IDs, arrays in text/date fields, and 1e99999999 amounts -> field errors, never 500.
    $this->put(route('rates.calendar.changes', $property->code), [
        'changes' => [[
            'rate_plan_id' => '99999999999999999999',
            'room_type_id' => $otherRoom->id,
            'date' => ['2026-10-05'],
            'amount' => '1e99999999',
        ]],
    ])->assertSessionHasErrors(['changes.0.rate_plan_id', 'changes.0.room_type_id', 'changes.0.date', 'changes.0.amount']);

    $this->put(route('rates.calendar.bulk.save', $property->code), [
        'from' => ['2026-10-05'],
        'to' => '2026-10-06',
        'plans' => [[
            'rate_plan_id' => '99999999999999999999',
            'room_types' => [[
                'room_type_id' => '99999999999999999999',
                'days' => [['weekday' => 1, 'amount' => '1e99999999']],
            ]],
        ]],
    ])->assertSessionHasErrors(['from', 'plans.0.rate_plan_id', 'plans.0.room_types.0.room_type_id', 'plans.0.room_types.0.days.0.amount']);
});
