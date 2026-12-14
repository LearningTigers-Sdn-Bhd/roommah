<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportGroup;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;

/**
 * One report of the registry. The screen, the PDF and the spreadsheets all call `rows()`, so they always match. Each
 * report is its own small class, not one large enum: the key names it, the definition describes it.
 */
interface ReportDefinition
{
    public function key(): ReportKey;

    public function label(): string;

    public function category(): ReportCategory;

    public function defaultOrientation(): PageOrientation;

    /**
     * The longest range the report accepts, or null for a report of one date.
     */
    public function maxRangeDays(): ?int;

    /**
     * The groupings the report offers, the first being the default. Empty when it does not group its rows.
     *
     * @return list<ReportGroup>
     */
    public function groups(): array;

    /**
     * The columns of the report in their default order.
     *
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array;

    public function defaultSort(): string;

    /**
     * Whether the report keeps its own row order, so the headers do not sort it.
     */
    public function fixedOrder(): bool;

    /**
     * The rows for the property and the filters, each with a stable `key`. With `$rowKeys`, only the rows with those
     * keys are returned; a key outside the filters is ignored.
     *
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array;

    /**
     * The chart above the table, or null when the report has none. It reads the rows the page already built.
     *
     * @param  list<ReportRow>  $rows
     * @return array<string, mixed>|null
     */
    public function chart(Property $property, ReportFilters $filters, array $rows): ?array;

    /**
     * Whether the report is open for this property. A report that is off answers 404 on its page, exports and layout.
     */
    public function available(Property $property): bool;

    /**
     * Whether the report needs the document permission on top of `reports.view`, because it lists identity numbers.
     */
    public function needsDocumentPermission(): bool;
}
