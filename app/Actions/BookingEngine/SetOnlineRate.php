<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use Illuminate\Support\Facades\DB;

final class SetOnlineRate
{
    public function __invoke(Property $property, int $ratePlanId, bool $bookable): void
    {
        DB::transaction(function () use ($property, $ratePlanId, $bookable): void {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $site = PropertyBookingSite::query()->where('property_id', $property->id)->lockForUpdate()->first();
            $plans = RatePlan::query()->where('property_id', $property->id);
            $plan = $plans->clone()->offerableOnline()->lockForUpdate()->findOrFail($ratePlanId);

            if ($plan->bookable_online === $bookable) {
                return;
            }

            if (! $bookable && $site?->isPublished() && ! $plans->bookableOnline()->whereKeyNot($ratePlanId)->exists()) {
                throw ActionRefused::because(__('Unpublish the site or enable another public rate first.'), 'last_public_rate');
            }

            $plan->forceFill(['bookable_online' => $bookable])->save();
        });
    }
}
