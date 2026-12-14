<?php

declare(strict_types=1);

namespace App\Services\Group;

use App\Data\Group\GroupPerformanceData;
use App\Data\Group\GroupScope;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Reports\HistoryForecastReport;
use Carbon\CarbonImmutable;

final class GroupPerformance
{
    public function __construct(private readonly HistoryForecastReport $report, private readonly CurrentBusinessDate $businessDate) {}

    public function __invoke(GroupScope $scope, ReportFilters $range, bool $monthly): GroupPerformanceData
    {
        $properties = $excluded = $currencyRows = $priorCurrencyRows = [];
        foreach ($scope->properties as $property) {
            if (! $scope->can($property, PermissionEnum::ReportsView) || $property->settings === null) {
                $excluded[] = $property->code;

                continue;
            }

            $currency = $property->settings->currency;
            $rows = $this->report->rows($property, $range);
            $prior = $monthly ? $this->previousYear($property, $range) : [];
            $currencyRows[$currency] ??= [];
            $priorCurrencyRows[$currency] ??= [];
            array_push($priorCurrencyRows[$currency], ...$prior);
            array_push($currencyRows[$currency], ...$rows);
            $properties[] = [
                'code' => $property->code, 'name' => $property->name, 'currency' => $currency,
                'periods' => $this->periods($rows, $monthly),
                'priorYear' => $this->periods($prior, $monthly),
                'totals' => $this->report->totals($rows)->figures,
            ];
        }

        $totals = [];
        ksort($currencyRows);
        foreach ($currencyRows as $currency => $rows) {
            $totals[] = [
                'currency' => $currency, 'periods' => $this->periods($rows, $monthly),
                'priorYear' => $this->periods($priorCurrencyRows[$currency], $monthly),
                'totals' => $this->report->totals($rows)->figures,
            ];
        }

        return new GroupPerformanceData($range->from, $range->to, $properties, $totals, $excluded);
    }

    /** @return list<ReportRow> */
    private function previousYear(Property $property, ReportFilters $range): array
    {
        $open = $this->businessDate->date($property);
        if ($open === null) {
            return [];
        }

        $from = CarbonImmutable::parse($range->from)->subYearNoOverflow();
        $to = CarbonImmutable::parse($range->to)->subYearNoOverflow()->min($open->subDay());

        return $to->lt($from) ? [] : $this->report->rows($property, new ReportFilters($from->toDateString(), $to->toDateString()));
    }

    /**
     * @param  list<ReportRow>  $rows
     * @return list<array{period: string, figures: array<string, int|string|null>}>
     */
    private function periods(array $rows, bool $monthly): array
    {
        $periods = [];
        foreach ($rows as $row) {
            $key = (string) $row->key;
            $periods[$monthly ? substr($key, 0, 7) : $key][] = $row;
        }

        ksort($periods);
        $totals = [];
        foreach ($periods as $period => $periodRows) {
            $totals[] = ['period' => $period, 'figures' => $this->report->totals($periodRows)->figures];
        }

        return $totals;
    }
}
