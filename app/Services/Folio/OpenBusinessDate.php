<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Models\BusinessDates\BusinessDate;
use App\Services\Folio\Contracts\AuditingDate;
use Carbon\CarbonImmutable;

/**
 * Resolves and locks a property's currently open business date inside a ledger write transaction.
 * Holding FOR UPDATE on the open business_dates row prevents a concurrent close from racing with postings.
 */
final class OpenBusinessDate
{
    public function lockForProperty(int $propertyId, ?AuditingDate $audit = null): ?CarbonImmutable
    {
        if ($audit !== null) {
            return $audit->lockForProperty($propertyId);
        }

        $businessDate = BusinessDate::query()
            ->where('property_id', $propertyId)
            ->where('status', BusinessDateStatus::Open->value)
            ->lockForUpdate()
            ->first();

        return $businessDate instanceof BusinessDate
            ? CarbonImmutable::parse($businessDate->date->toDateString())->startOfDay()
            : null;
    }
}
