<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\CostRecurrence;
use App\Exceptions\ActionRefused;
use App\Models\Owners\PropertyCost;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class StopPropertyCost
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Ends a monthly cost after the given month. That month is still charged in full.
     */
    public function __invoke(Property $property, User $actor, PropertyCost $propertyCost, CarbonImmutable $lastMonth): bool
    {
        return DB::transaction(function () use ($property, $actor, $propertyCost, $lastMonth): bool {
            $cost = PropertyCost::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($propertyCost->id);
            $endsOn = $lastMonth->endOfMonth()->startOfDay();

            if ($cost->archived_at !== null) {
                throw ActionRefused::because(__('This cost has been archived.'), 'cost_archived');
            }

            if ($cost->recurrence !== CostRecurrence::Monthly) {
                throw ActionRefused::because(__('Only monthly costs can stop repeating.'), 'cost_not_monthly');
            }

            if ($endsOn->lessThan($cost->starts_on)) {
                throw ActionRefused::because(__('Choose a month on or after the month the cost starts.'), 'cost_stop_before_start');
            }

            if ($cost->ends_on?->equalTo($endsOn)) {
                return false;
            }

            $cost->forceFill(['ends_on' => $endsOn])->save();

            ($this->log)($cost, $actor, $property->id, 'property-cost.stopped', 'Property cost stopped', ['ends_on' => $endsOn->toDateString()]);

            return true;
        });
    }
}
