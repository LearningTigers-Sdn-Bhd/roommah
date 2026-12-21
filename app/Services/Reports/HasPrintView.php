<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Models\Property\Property;

/** A report that prints its own PDF layout instead of the shared table. */
interface HasPrintView
{
    public function printView(): string;

    /**
     * @param  list<ReportRow>  $rows
     * @return array<string, mixed> Extra view data beside the rows.
     */
    public function printData(Property $property, ReportFilters $filters, array $rows): array;
}
