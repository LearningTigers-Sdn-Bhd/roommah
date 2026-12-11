<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Enums\Property\PropertyStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReactivateProperty
{
    public function __invoke(User $admin, Property $property): Property
    {
        return DB::transaction(function () use ($admin, $property): Property {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $previousStatus = $locked->suspended_from_status;

            if (
                $locked->status !== PropertyStatus::Suspended
                || ! $previousStatus instanceof PropertyStatus
                || ! $locked->status->canTransitionTo($previousStatus)
            ) {
                throw ActionRefused::because(
                    __('Only a suspended property can be reactivated.'),
                    'property_not_suspended',
                );
            }

            $locked->forceFill([
                'status' => $previousStatus,
                'suspended_from_status' => null,
                'suspended_at' => null,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($admin)
                ->event('property.reactivated')
                ->withProperties([
                    'from' => PropertyStatus::Suspended->value,
                    'to' => $previousStatus->value,
                ])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property reactivated');

            return $locked->refresh();
        });
    }
}
