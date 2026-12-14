<?php

declare(strict_types=1);

use App\Enums\Rates\InclusionEnd;
use App\Enums\Rates\InclusionStart;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MealsTestHelper;
use Tests\Support\PropertyTestHelper;

function mealCountsUrl(string $code, string $query = ''): string
{
    return "/p/{$code}/reports/meal-counts{$query}";
}

/**
 * @return array{0: Property, 1: User, 2: RatePlan}
 */
function breakfastDinnerPlan(): array
{
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();
    $plan = RatePlan::factory()->for($property)->create();
    MealsTestHelper::include($plan, MealsTestHelper::period($property, 'Breakfast'), InclusionStart::DayAfterArrival, InclusionEnd::DepartureDay);
    MealsTestHelper::include($plan, MealsTestHelper::period($property, 'Dinner'), InclusionStart::ArrivalDay, InclusionEnd::NightBeforeDeparture);

    return [$property, $staff, $plan];
}

test('counts split adults and children per date and meal, in meal time order', function () {
    [$property, $staff, $plan] = breakfastDinnerPlan();
    MealsTestHelper::stay($plan, '2026-10-14', '2026-10-16', adults: 2, children: 1);
    MealsTestHelper::stay($plan, '2026-10-15', '2026-10-16', adults: 1);

    $this->actingAs($staff)->get(mealCountsUrl($property->code, '?from=2026-10-14&to=2026-10-16'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('meals/counts')
            ->where('from', '2026-10-14')
            ->has('rows', 4)
            ->where('rows.0', ['date' => '2026-10-14', 'mealPeriodId' => MealsTestHelper::period($property, 'Dinner')->id, 'mealPeriodName' => 'Dinner', 'adults' => 2, 'children' => 1, 'guests' => 3])
            ->where('rows.1.mealPeriodName', 'Breakfast')
            ->where('rows.1.guests', 3)
            ->where('rows.2.mealPeriodName', 'Dinner')
            ->where('rows.2.adults', 3)
            ->where('rows.2.children', 1)
            ->where('rows.3.date', '2026-10-16')
            ->where('rows.3.guests', 4));
});

test('only the requested dates are counted and the page defaults to the business date', function () {
    [$property, $staff, $plan] = breakfastDinnerPlan();
    MealsTestHelper::stay($plan, '2026-10-13', '2026-10-16');

    $this->actingAs($staff)->get(mealCountsUrl($property->code, '?from=2026-10-15&to=2026-10-15'))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 2)->where('rows.0.date', '2026-10-15'));

    $this->get(mealCountsUrl($property->code))
        ->assertInertia(fn (Assert $page) => $page->where('from', '2026-10-14')->where('to', '2026-10-14')->has('rows', 2));
});

test('cancelled, no-show and day use stays and plans without a meal are not counted', function () {
    [$property, $staff, $plan] = breakfastDinnerPlan();
    $roomOnly = RatePlan::factory()->for($property)->create();
    MealsTestHelper::stay($plan, '2026-10-14', '2026-10-16', status: UnitStatus::Cancelled);
    MealsTestHelper::stay($plan, '2026-10-14', '2026-10-16', status: UnitStatus::NoShow);
    MealsTestHelper::stay($roomOnly, '2026-10-14', '2026-10-16');
    ReservationUnit::factory()->create([
        'property_id' => $property->id, 'rate_plan_id' => $plan->id, 'stay_type' => StayType::DayUse,
        'arrival_date' => '2026-10-14', 'departure_date' => '2026-10-14',
    ]);
    ReservationUnit::factory()->checkedOut()->create([
        'property_id' => $property->id, 'rate_plan_id' => $plan->id, 'arrival_date' => '2026-10-14', 'departure_date' => '2026-10-15', 'adults' => 1,
    ]);

    $this->actingAs($staff)->get(mealCountsUrl($property->code, '?from=2026-10-14&to=2026-10-15'))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 2)->where('rows.0.guests', 1)->where('rows.1.guests', 1));
});

test('another property\'s stays and plans never leak into the counts', function () {
    [$property, $staff] = breakfastDinnerPlan();
    [, , $foreignPlan] = breakfastDinnerPlan();
    MealsTestHelper::stay($foreignPlan, '2026-10-14', '2026-10-16');

    $this->actingAs($staff)->get(mealCountsUrl($property->code, '?from=2026-10-14&to=2026-10-16'))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 0));
});

test('a switched off period keeps the meals of existing bookings', function () {
    [$property, $staff, $plan] = breakfastDinnerPlan();
    MealsTestHelper::stay($plan, '2026-10-14', '2026-10-15');
    MealsTestHelper::period($property, 'Dinner')->update(['active' => false]);

    $this->actingAs($staff)->get(mealCountsUrl($property->code, '?from=2026-10-14&to=2026-10-15'))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 2));
});

test('the range is validated and limited', function (string $query) {
    [$property, $staff] = breakfastDinnerPlan();

    $this->actingAs($staff)->get(mealCountsUrl($property->code, $query))->assertSessionHasErrors();
})->with([
    'bad date' => ['?from=tomorrow'],
    'to before from' => ['?from=2026-10-15&to=2026-10-14'],
    'more than 31 days' => ['?from=2026-10-01&to=2026-11-01'],
]);

test('exactly 31 days are allowed', function () {
    [$property, $staff] = breakfastDinnerPlan();

    $this->actingAs($staff)->get(mealCountsUrl($property->code, '?from=2026-10-01&to=2026-10-31'))->assertOk();
});

test('the counts need reports permission', function () {
    ['property' => $property] = MealsTestHelper::world();
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($housekeeper)->get(mealCountsUrl($property->code))->assertForbidden();
});

test('the counts page reads in a fixed number of queries', function () {
    [$property, $staff, $plan] = breakfastDinnerPlan();
    foreach (range(1, 10) as $_) {
        MealsTestHelper::stay($plan, '2026-10-14', '2026-10-16');
    }
    $this->actingAs($staff)->get(mealCountsUrl($property->code, '?from=2026-10-14&to=2026-10-16'));

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(mealCountsUrl($property->code, '?from=2026-10-14&to=2026-10-16'))->assertOk();
    $withTenStays = count(DB::getQueryLog());

    foreach (range(1, 10) as $_) {
        MealsTestHelper::stay($plan, '2026-10-14', '2026-10-16');
    }

    DB::flushQueryLog();
    $this->get(mealCountsUrl($property->code, '?from=2026-10-14&to=2026-10-16'))->assertOk();

    expect(count(DB::getQueryLog()))->toBe($withTenStays);
});

test('the database keeps an inclusion\'s meal period inside its own property', function () {
    [$property, , $plan] = breakfastDinnerPlan();
    $foreign = MealsTestHelper::world()['property'];

    expect(fn () => MealsTestHelper::include($plan, MealsTestHelper::period($foreign, 'Lunch'), InclusionStart::ArrivalDay, InclusionEnd::DepartureDay))
        ->toThrow(QueryException::class);
});
