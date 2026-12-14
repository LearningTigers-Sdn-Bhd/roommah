<?php

declare(strict_types=1);

namespace App\Services\Group;

use App\Data\Group\GroupScope;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Enums\Staff\PermissionEnum;
use App\Services\Reports\HasTotals;
use App\Services\Reports\ReportRegistry;

final class GroupPropertyReports
{
    public const array REPORTS = [
        'arrivals', 'departures', 'in-house', 'checked-out', 'occupancy', 'revenue',
        'daily-revenue', 'daily-charges', 'tax', 'payments', 'night-audit-history',
    ];

    public function __construct(private readonly ReportRegistry $registry) {}

    /**
     * @return array{label: string, from: string, to: string, properties: list<array{code: string, name: string, currency: ?string, columns: list<ReportColumn>, rows: list<array<string, string>>, rowCount: int, totals: ?ReportTotals}>, excludedProperties: list<string>}
     */
    public function __invoke(GroupScope $scope, ReportKey $key, ReportFilters $range, int $page): array
    {
        $report = $this->registry->definition($key);
        $max = $report->maxRangeDays() ?? 1;
        $filters = new ReportFilters($range->clampedFrom($max), $range->to, $report->groups()[0] ?? null);
        $data = $excluded = [];

        foreach ($scope->properties as $property) {
            if (! $scope->can($property, PermissionEnum::ReportsView) || $property->settings === null || ! $report->available($property)
                || $report->needsDocumentPermission()
                || ($report->category() === ReportCategory::FrontDesk && ! $scope->can($property, PermissionEnum::GuestsView))) {
                $excluded[] = $property->code;

                continue;
            }

            $rows = $report->rows($property, $filters);
            $data[] = [
                'code' => $property->code, 'name' => $property->name, 'currency' => $property->settings->currency,
                'columns' => $report->columns($property), 'rowCount' => count($rows),
                'rows' => array_map(static fn (ReportRow $row): array => $row->cells(), array_slice($rows, ($page - 1) * 50, 50)),
                'totals' => $report instanceof HasTotals ? $report->totals($rows) : null,
            ];
        }

        return ['label' => $report->label(), 'from' => $filters->from, 'to' => $filters->to, 'properties' => $data, 'excludedProperties' => $excluded];
    }
}
