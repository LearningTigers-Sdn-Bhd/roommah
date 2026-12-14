<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Reports\ReportGroup;
use App\Models\Property\Property;

/**
 * The parts of a report that most reports share: it is always available, has no extra permission and groups nothing.
 * A report overrides only what differs.
 */
abstract class AbstractReport implements ReportDefinition
{
    /**
     * @return list<ReportGroup>
     */
    public function groups(): array
    {
        return [];
    }

    public function available(Property $property): bool
    {
        return true;
    }

    public function needsDocumentPermission(): bool
    {
        return false;
    }

    public function fixedOrder(): bool
    {
        return false;
    }
}
