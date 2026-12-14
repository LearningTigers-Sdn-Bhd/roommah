<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;

/**
 * A report that protects identity numbers: its exports are audited when full numbers leave the system, and its page
 * needs the extra document permission. The report decides which columns hold a number.
 */
interface ShowsIdentityNumbers
{
    /**
     * The column keys whose values are identity numbers.
     *
     * @return list<string>
     */
    public function identityColumns(): array;

    /**
     * Whether this export holds a full identity number, so it must be logged.
     *
     * @param  list<ReportRow>  $rows
     */
    public function exportHasIdentityNumbers(Property $property, ReportKey $key, ReportFilters $filters, array $rows): bool;
}
