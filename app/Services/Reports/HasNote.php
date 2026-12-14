<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Models\Property\Property;

/**
 * A report with a note under its title: a caveat the reader must see (today's status on a past date, a missing
 * nationality), on the screen, in the PDF and in the exports.
 */
interface HasNote
{
    public function note(Property $property, ReportFilters $filters): ?string;
}
