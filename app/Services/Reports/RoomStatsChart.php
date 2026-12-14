<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use Carbon\CarbonImmutable;

/**
 * The chart above Occupancy and History & forecast: one bar series for each chosen figure, a point per day, or per
 * month past 62 days. A month point is the report's own total over that month's rows, so the chart adds up to the table.
 * It reads the rows the page already built, so it never runs a query.
 */
final class RoomStatsChart
{
    public const int DAILY_UP_TO_DAYS = 62;

    /**
     * @param  list<ReportRow>  $rows
     * @param  array<string, string>  $series  The column key and its label.
     * @return array<string, mixed>
     */
    public function make(array $rows, array $series, ReportFilters $filters, HasTotals $report): array
    {
        $monthly = $filters->days() > self::DAILY_UP_TO_DAYS;
        $groups = [];
        foreach ($rows as $row) {
            $date = (string) $row->values()['date'];
            $groups[$monthly ? substr($date, 0, 7) : $date][] = $row;
        }

        ksort($groups);
        $points = [];
        foreach ($groups as $key => $group) {
            $date = CarbonImmutable::parse($monthly ? $key.'-01' : $key);
            $points[] = [
                'label' => $date->format($monthly ? 'M Y' : 'j M Y'),
                'values' => $report->totals($group)->figures,
            ];
        }

        $chart = ['basis' => 'mixed', 'series' => []];
        foreach ($series as $column => $label) {
            $chart['series'][] = [
                'key' => $column,
                'label' => $label,
                'points' => array_map(
                    static fn (array $point): array => ['label' => $point['label'], 'value' => $point['values'][$column]],
                    $points,
                ),
            ];
        }

        return $chart;
    }
}
