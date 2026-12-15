<?php

declare(strict_types=1);

namespace App\Data\Reports;

use App\Enums\Reports\ReportCategory;
use Spatie\LaravelData\Data;

/**
 * The props of one report page. Rows are sent as display cells keyed by column key, so the page renders any report
 * from the same layout contract. The owner builds the screen; this object is that contract.
 */
final class ReportPageData extends Data
{
    /**
     * @param  list<ReportLayoutColumnData>  $columns
     * @param  list<array{key: int|string, cells: array<string, string>}>  $rows
     * @param  array{current_page: int, last_page: int, per_page: int, total: int}  $pagination
     * @param  array<string, string>|null  $totals
     * @param  array<string, string>  $filters
     * @param  list<array{value: string, label: string}>  $orientationOptions
     * @param  list<array{value: string, label: string}>  $groupOptions
     * @param  list<array{label: string, href: string, active: bool}>  $tabs
     * @param  array<string, mixed>|null  $chart
     */
    public function __construct(
        public string $report,
        public string $title,
        public ReportCategory $category,
        public ReportLayoutData $layout,
        public array $columns,
        public array $rows,
        public array $pagination,
        public ?array $totals,
        public array $filters,
        public string $sort,
        public ?int $maxRangeDays,
        public bool $oneDate,
        public bool $fixedOrder,
        public bool $canEditLayout,
        public bool $canExport,
        public string $currency,
        public string $businessDate,
        public ?string $note,
        public array $orientationOptions,
        public array $groupOptions,
        public array $tabs = [],
        public ?array $chart = null,
    ) {}
}
