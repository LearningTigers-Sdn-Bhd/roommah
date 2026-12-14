<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Reports\ReportKey;
use App\Enums\Reports\SpreadsheetFormat;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;

/**
 * Writes one activity entry when a PDF or spreadsheet leaves the system with a full identity number. The entry holds
 * the report, the dates, the row count and the format, never a number: the export is audited without the document
 * contents reaching the log. A masked export and a page view write nothing.
 */
final class LogIdentityExport
{
    public function __invoke(User $actor, Property $property, ReportKey $key, ReportFilters $filters, int $rows, ?SpreadsheetFormat $format): void
    {
        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('report.exported_identity_numbers')
            ->withProperties([
                'property_id' => $property->id,
                'report_key' => $key->value,
                'from' => $filters->from,
                'to' => $filters->to,
                'rows' => $rows,
                'format' => $format->value ?? 'pdf',
            ])
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Report exported with full ID numbers');
    }
}
