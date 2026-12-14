<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Models\Property\Property;

/** Detail reports fetch their models in batches. Only the page and PDF need the full display rows. */
abstract class StreamingReport extends AbstractReport implements HasTotals
{
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        return iterator_to_array($this->streamRows($property, $filters, $rowKeys), false);
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return iterable<ReportRow>
     */
    abstract public function streamRows(Property $property, ReportFilters $filters, ?array $rowKeys = null): iterable;

    /** @param iterable<ReportRow> $rows */
    abstract public function totals(iterable $rows): ReportTotals;
}
