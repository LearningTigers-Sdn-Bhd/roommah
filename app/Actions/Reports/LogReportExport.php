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
 * Logs every report export, so an auditor can see who took data out of the system, for which dates and how many rows.
 * The entry never holds a row value: only the report, the dates, the count and the format.
 */
final class LogReportExport
{
    public function __invoke(User $actor, Property $property, ReportKey $key, ReportFilters $filters, int $rows, ?SpreadsheetFormat $format, bool $withIdentityNumbers = false): void
    {
        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('report.exported')
            ->withProperties([
                'property_id' => $property->id,
                'report_key' => $key->value,
                'from' => $filters->from,
                'to' => $filters->to,
                'rows' => $rows,
                'format' => $format->value ?? 'pdf',
                'identity_numbers' => $withIdentityNumbers,
            ])
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Report exported');
    }
}
