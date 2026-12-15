<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportPageData;
use App\Data\Reports\ReportRow;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportGroup;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Http\Request;

/**
 * Builds the props of a report page from its definition: the resolved layout, the sorted and paged rows as display
 * cells, the totals of the whole filtered set, and the filters that go back into the URL. It reads only.
 */
final class ReportPageBuilder
{
    public function __construct(
        private ReportLayoutResolver $layoutResolver,
        private ReportPage $page,
        private ReportRegistry $registry,
        private PropertyBusinessDate $businessDate,
    ) {}

    /**
     * @param  list<ReportRow>  $rows  The full filtered list, before sorting and paging.
     */
    public function build(Property $property, ReportDefinition $report, ReportFilters $filters, array $rows, string $sort, int $page, Request $request, bool $canEditLayout): ReportPageData
    {
        $layout = $this->layoutResolver->resolve($property, $report);
        $key = $report->key();

        [$paginator, $sort] = $this->page->paginate(
            rows: $rows,
            sort: $sort,
            defaultSort: $report->defaultSort(),
            columnKeys: $layout->visibleKeys(),
            page: $page,
            path: $request->url(),
            fixedOrder: $report->fixedOrder(),
        );

        $totals = $report instanceof HasTotals ? $report->totals($rows) : null;
        $columns = $layout->visibleColumns();

        return new ReportPageData(
            report: $key->value,
            title: $report->label(),
            category: $report->category(),
            layout: $layout,
            columns: $columns,
            rows: array_values(array_map(
                static fn (ReportRow $row): array => ['key' => $row->key, 'cells' => $row->cells()],
                $paginator->items(),
            )),
            pagination: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            totals: $totals?->cellsFor($columns),
            filters: $filters->query($report->maxRangeDays() === null),
            sort: $sort,
            maxRangeDays: $report->maxRangeDays(),
            oneDate: $report->maxRangeDays() === null,
            fixedOrder: $report->fixedOrder(),
            canEditLayout: $canEditLayout,
            canExport: true,
            currency: (string) ($property->loadMissing('settings')->settings->currency ?? ''),
            businessDate: $this->businessDate->date($property)->toDateString(),
            note: $report instanceof HasNote ? $report->note($property, $filters) : null,
            orientationOptions: PageOrientation::options(),
            groupOptions: ReportGroup::options($report->groups()),
            tabs: $this->tabs($property, $report),
            chart: $report->chart($property, $filters, $rows),
        );
    }

    /**
     * The other reports of the same category, for the sidebar of the page.
     *
     * @return list<array{label: string, href: string, active: bool}>
     */
    private function tabs(Property $property, ReportDefinition $report): array
    {
        $tabs = [];

        foreach ($this->registry->availableKeys($property) as $key) {
            $other = $this->registry->definition($key);

            if ($other->category() !== $report->category()) {
                continue;
            }

            $tabs[] = [
                'label' => $other->label(),
                'href' => route('reports.show', ['property' => $property->code, 'report' => $key->value]),
                'active' => $key === $report->key(),
            ];
        }

        return $tabs;
    }
}
