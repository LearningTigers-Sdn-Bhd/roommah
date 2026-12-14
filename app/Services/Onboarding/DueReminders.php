<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class DueReminders
{
    private const string IDLE_SINCE = 'coalesce(onboarding_last_activity_at, onboarding_started_at, created_at)';

    /** @return Builder<Property> */
    public function candidates(CarbonImmutable $at): Builder
    {
        return Property::query()->where('status', PropertyStatus::Onboarding)
            ->where('onboarding_reminder_stage', '<', 2)
            ->whereRaw(self::IDLE_SINCE.' <= ?', [$at->subDay()])
            ->where(fn (Builder $query) => $query->where('onboarding_reminder_stage', 0)
                ->orWhereRaw(self::IDLE_SINCE.' <= ?', [$at->subDays(3)]));
    }

    public function stage(Property $property, CarbonImmutable $at): int
    {
        $since = $property->onboarding_last_activity_at ?? $property->onboarding_started_at ?? $property->created_at;

        return match (true) {
            $since === null => 0,
            $since->lte($at->subDays(3)) => 2,
            $since->lte($at->subDay()) => 1,
            default => 0,
        };
    }
}
