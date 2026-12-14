<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;

final class LogCommissionPeriod
{
    public function __invoke(Property $property, User $admin, PropertyCommissionPeriod $period, string $event, string $message): void
    {
        activity()->performedOn($property)->causedBy($admin)->event($event)->withProperties([
            'period_id' => $period->id,
            'service' => $period->service->value,
            'starts_on' => $period->starts_on->toDateString(),
            'ends_on' => $period->ends_on?->toDateString(),
        ])->tap(static function (Activity $activity) use ($property): void {
            $activity->property_id = $property->id;
        })->log($message);
    }
}
