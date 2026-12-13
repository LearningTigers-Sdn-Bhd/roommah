<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Enums\FrontDesk\OccupancyPosition;
use App\Enums\FrontDesk\TimelineOccupancyRows;
use App\Models\FrontDesk\TimelineSetting;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Updates property-level Timeline View settings (occupancy rows, position, and default rate plan).
 */
final class UpdateTimelineSettings
{
    public function __invoke(
        User $actor,
        Property $property,
        OccupancyPosition $occupancyPosition,
        TimelineOccupancyRows $occupancyRows,
        ?int $defaultRatePlanId,
    ): TimelineSetting {
        return DB::transaction(function () use ($actor, $property, $occupancyPosition, $occupancyRows, $defaultRatePlanId): TimelineSetting {
            if ($defaultRatePlanId !== null) {
                $exists = RatePlan::query()
                    ->where('property_id', $property->id)
                    ->whereKey($defaultRatePlanId)
                    ->whereNull('archived_at')
                    ->exists();

                if (! $exists) {
                    throw new InvalidArgumentException('The selected rate plan must be an active rate plan of this property.');
                }
            }

            $setting = TimelineSetting::query()->updateOrCreate(
                ['property_id' => $property->id],
                [
                    'occupancy_position' => $occupancyPosition->value,
                    'occupancy_rows' => $occupancyRows->value,
                    'default_rate_plan_id' => $defaultRatePlanId,
                ],
            );

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('timeline_settings.updated')
                ->withProperties([
                    'property_id' => $property->id,
                    'occupancy_position' => $occupancyPosition->value,
                    'occupancy_rows' => $occupancyRows->value,
                    'default_rate_plan_id' => $defaultRatePlanId,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Timeline settings updated');

            return $setting->refresh();
        });
    }
}
