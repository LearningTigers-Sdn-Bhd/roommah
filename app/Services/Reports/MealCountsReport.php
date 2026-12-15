<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Reports\ReportKey;
use App\Features\Meals;
use App\Models\Property\Property;
use App\Services\Meals\MealCounts;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;

final class MealCountsReport extends ExtrasReport
{
    public function __construct(private MealCounts $source) {}

    public function key(): ReportKey
    {
        return ReportKey::MealCounts;
    }

    public function label(): string
    {
        return __('Meal counts');
    }

    public function available(Property $property): bool
    {
        return Feature::for($property)->active(Meals::class);
    }

    public function maxRangeDays(): int
    {
        return 31;
    }

    protected function headings(): array
    {
        return ['date' => __('Date'), 'meal' => __('Meal'), 'adults' => __('Adults'), 'children' => __('Children'), 'total' => __('Total')];
    }

    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $rows = [];
        foreach ($this->source->between($property, CarbonImmutable::parse($filters->from), CarbonImmutable::parse($filters->to)) as $meal) {
            $rows[$meal->date.':'.$meal->mealPeriodId] = ['date' => $meal->date, 'meal' => $meal->mealPeriodName, 'adults' => $meal->adults, 'children' => $meal->children, 'total' => $meal->guests];
        }

        return $this->selected($rows, $rowKeys);
    }
}
