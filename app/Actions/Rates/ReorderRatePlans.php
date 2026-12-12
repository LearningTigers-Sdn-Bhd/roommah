<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReorderRatePlans
{
    /**
     * Set the display order of the property's active rate plans.
     *
     * @param  list<int>  $orderedIds
     */
    public function __invoke(Property $property, User $actor, array $orderedIds): void
    {
        DB::transaction(function () use ($property, $actor, $orderedIds): void {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            $active = $lockedProperty->ratePlans()->active()->lockForUpdate()->pluck('id')->all();

            if (count($orderedIds) !== count($active) || array_diff($orderedIds, $active) !== []) {
                throw ActionRefused::because(
                    __('The rate plans changed. Reload the page and try again.'),
                    'rate_plan_order_stale',
                );
            }

            foreach ($orderedIds as $index => $id) {
                $lockedProperty->ratePlans()->whereKey($id)->update(['position' => $index + 1]);
            }

            activity()
                ->causedBy($actor)
                ->event('rate_plan.reordered')
                ->withProperties(['property_id' => $lockedProperty->id, 'order' => $orderedIds])
                ->tap(static function (Activity $activity) use ($lockedProperty): void {
                    $activity->property_id = $lockedProperty->id;
                })
                ->log('Rate plans reordered');
        });
    }
}
