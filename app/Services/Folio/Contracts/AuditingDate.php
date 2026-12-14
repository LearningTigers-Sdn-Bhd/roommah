<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use Carbon\CarbonImmutable;

interface AuditingDate
{
    /** Lock the claimed date in the posting transaction or refuse stale ownership. */
    public function lockForProperty(int $propertyId): CarbonImmutable;
}
