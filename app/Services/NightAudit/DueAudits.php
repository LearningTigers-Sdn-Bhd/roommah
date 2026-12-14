<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use DateTimeZone;

final class DueAudits
{
    public function dueAt(Property $property, CarbonImmutable $date): ?CarbonImmutable
    {
        $settings = $property->loadMissing('settings')->settings;

        if ($settings === null || ! $settings->auto_audit_enabled
            || ! in_array($settings->time_zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return null;
        }

        // Advance the date label before constructing local time; DST can change the UTC offset.
        $nextDay = CarbonImmutable::parse($date->toDateString(), 'UTC')->addDay()->toDateString();

        return CarbonImmutable::parse($nextDay.' '.$settings->audit_time, $settings->time_zone);
    }
}
