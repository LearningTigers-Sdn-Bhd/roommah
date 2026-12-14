<?php

declare(strict_types=1);

namespace App\Services\Meals;

use App\Data\Meals\MealEntitlementData;
use App\Data\Meals\MealInclusionData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class MealEntitlementResolver
{
    /**
     * The meals a stay is owed, one row per date and meal period, sorted by date then meal start time.
     * Every guest gets every meal. Two inclusions for one period never feed a guest twice. Periods switched off later
     * keep their meals. When boat times are supplied, the guests must be at the property during the meal period.
     *
     * @param  iterable<MealInclusionData>  $inclusions
     * @return Collection<int, MealEntitlementData>
     */
    public function resolve(CarbonImmutable $arrival, CarbonImmutable $departure, int $guests, iterable $inclusions, ?string $boatArrival = null, ?string $boatDeparture = null): Collection
    {
        if ($guests < 1) {
            return collect();
        }

        /** @var array<string, array{startsAt: string, data: MealEntitlementData}> $rows */
        $rows = [];

        foreach ($inclusions as $inclusion) {
            $last = $inclusion->endsOn->lastDate($departure);

            for ($date = $inclusion->startsOn->firstDate($arrival); $date->lte($last); $date = $date->addDay()) {
                if (($boatArrival !== null && $inclusion->mealPeriodEndsAt !== null && $date->isSameDay($arrival) && $boatArrival >= $inclusion->mealPeriodEndsAt)
                    || ($boatDeparture !== null && $date->isSameDay($departure) && $boatDeparture <= $inclusion->mealPeriodStartsAt)) {
                    continue;
                }

                $day = $date->toDateString();
                $rows[$day.'|'.$inclusion->mealPeriodId] = [
                    'startsAt' => $inclusion->mealPeriodStartsAt,
                    'data' => new MealEntitlementData($day, $inclusion->mealPeriodId, $inclusion->mealPeriodName, $guests),
                ];
            }
        }

        return collect($rows)
            ->sortBy([
                fn (array $a, array $b): int => [$a['data']->date, $a['startsAt'], $a['data']->mealPeriodId] <=> [$b['data']->date, $b['startsAt'], $b['data']->mealPeriodId],
            ])
            ->map(fn (array $row): MealEntitlementData => $row['data'])
            ->values();
    }
}
