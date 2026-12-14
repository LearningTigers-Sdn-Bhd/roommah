<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\ForecastMonthData;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;

/**
 * The next twelve months of an owner, starting with the current business month. It uses the statement calculator, so a
 * forecast month is what a statement for that month would say today. Nothing is stored.
 */
final class OwnerForecast
{
    public const int MONTHS = 12;

    public function __construct(
        private readonly OwnerStatementCalculator $calculator,
        private readonly OwnerStatementDirectory $directory,
    ) {}

    /**
     * @return list<ForecastMonthData>
     */
    public function for(Property $property, UnitOwner $owner): array
    {
        $first = $this->directory->businessDate($property)->startOfMonth();
        $months = [];

        foreach ($this->calculator->forecast($owner, $first, self::MONTHS) as $figures) {
            $months[] = new ForecastMonthData(
                month: $figures->month->format('Y-m'),
                current: $figures->month->equalTo($first),
                nights: array_sum(array_map(static fn (StatementLineFigures $line): int => $line->nights, $figures->lines)),
                revenue: $figures->revenue,
                costs: $figures->costs,
                net: $figures->net,
                ownerAmount: $figures->ownerAmount,
            );
        }

        return $months;
    }
}
