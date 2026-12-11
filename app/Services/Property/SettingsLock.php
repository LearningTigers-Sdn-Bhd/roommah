<?php

declare(strict_types=1);

namespace App\Services\Property;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;

/**
 * Core identity and operating settings (country, currency, time zone) lock once
 * a property has gone live, because money and business dates depend on them.
 */
final class SettingsLock
{
    public function locksCoreSettings(Property $property): bool
    {
        return $property->status === PropertyStatus::Live || $property->went_live_at !== null;
    }
}
