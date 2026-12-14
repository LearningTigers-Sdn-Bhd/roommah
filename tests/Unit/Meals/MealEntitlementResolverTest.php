<?php

declare(strict_types=1);

use App\Data\Meals\MealInclusionData;
use App\Enums\Rates\InclusionEnd;
use App\Enums\Rates\InclusionStart;
use App\Services\Meals\MealEntitlementResolver;
use Carbon\CarbonImmutable;

function inclusion(int $periodId, string $startsAt, InclusionStart $start, InclusionEnd $end): MealInclusionData
{
    return new MealInclusionData($periodId, 'Period '.$periodId, $startsAt, $start, $end);
}

function breakfastInclusion(): MealInclusionData
{
    return inclusion(1, '07:00', InclusionStart::DayAfterArrival, InclusionEnd::DepartureDay);
}

function dinnerInclusion(): MealInclusionData
{
    return inclusion(3, '19:00', InclusionStart::ArrivalDay, InclusionEnd::NightBeforeDeparture);
}

/**
 * @param  list<MealInclusionData>  $inclusions
 * @return list<string>
 */
function resolved(string $arrival, string $departure, int $guests, array $inclusions): array
{
    return (new MealEntitlementResolver)
        ->resolve(CarbonImmutable::parse($arrival), CarbonImmutable::parse($departure), $guests, $inclusions)
        ->map(fn ($row): string => "{$row->date} #{$row->mealPeriodId} x{$row->guests}")
        ->all();
}

test('breakfast and dinner follow their windows and sort by date then meal time', function () {
    expect(resolved('2026-10-01', '2026-10-03', 2, [dinnerInclusion(), breakfastInclusion()]))->toBe([
        '2026-10-01 #3 x2',
        '2026-10-02 #1 x2',
        '2026-10-02 #3 x2',
        '2026-10-03 #1 x2',
    ]);
});

test('a full board plan with hi-tea lists every period in meal order', function () {
    $lunch = inclusion(2, '12:00', InclusionStart::DayAfterArrival, InclusionEnd::NightBeforeDeparture);
    $hiTea = inclusion(9, '15:30', InclusionStart::ArrivalDay, InclusionEnd::DepartureDay);

    expect(resolved('2026-10-01', '2026-10-03', 3, [dinnerInclusion(), $hiTea, $lunch, breakfastInclusion()]))->toBe([
        '2026-10-01 #9 x3',
        '2026-10-01 #3 x3',
        '2026-10-02 #1 x3',
        '2026-10-02 #2 x3',
        '2026-10-02 #9 x3',
        '2026-10-02 #3 x3',
        '2026-10-03 #1 x3',
        '2026-10-03 #9 x3',
    ]);
});

test('two inclusions for one period merge their dates and never feed a guest twice', function () {
    $early = inclusion(1, '07:00', InclusionStart::ArrivalDay, InclusionEnd::NightBeforeDeparture);

    expect(resolved('2026-10-01', '2026-10-03', 2, [$early, breakfastInclusion()]))->toBe([
        '2026-10-01 #1 x2',
        '2026-10-02 #1 x2',
        '2026-10-03 #1 x2',
    ]);
});

test('a window that starts after it ends, no guests and no inclusions serve nothing', function () {
    $backwards = inclusion(4, '10:30', InclusionStart::DayAfterArrival, InclusionEnd::NightBeforeDeparture);

    expect(resolved('2026-10-01', '2026-10-02', 2, [$backwards]))->toBe([])
        ->and(resolved('2026-10-01', '2026-10-01', 2, [dinnerInclusion()]))->toBe([])
        ->and(resolved('2026-10-01', '2026-10-03', 0, [breakfastInclusion()]))->toBe([])
        ->and(resolved('2026-10-01', '2026-10-03', 2, []))->toBe([]);
});

test('times of day on the dates are ignored', function () {
    expect(resolved('2026-10-01 23:30', '2026-10-02 00:15', 1, [breakfastInclusion(), dinnerInclusion()]))->toBe([
        '2026-10-01 #3 x1',
        '2026-10-02 #1 x1',
    ]);
});
