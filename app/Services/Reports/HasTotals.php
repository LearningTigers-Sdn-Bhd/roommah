<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;

/**
 * A report that has a total row. It works on the rows it gets, so the screen covers every row that matches the filters
 * and an export covers only the selected rows.
 */
interface HasTotals
{
    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals;
}
