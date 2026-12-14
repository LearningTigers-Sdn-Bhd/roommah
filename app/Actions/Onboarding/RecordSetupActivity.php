<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;

final class RecordSetupActivity
{
    public function __invoke(Property $property): void
    {
        Property::query()->whereKey($property->id)->where('status', PropertyStatus::Onboarding)
            ->update(['onboarding_last_activity_at' => now(), 'onboarding_reminder_stage' => 0]);
    }
}
