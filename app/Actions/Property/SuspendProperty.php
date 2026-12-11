<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Enums\Property\PropertyStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SuspendProperty
{
    public function __invoke(User $admin, Property $property): Property
    {
        return DB::transaction(function () use ($admin, $property): Property {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $previousStatus = $locked->status;

            if (! $previousStatus->canTransitionTo(PropertyStatus::Suspended)) {
                throw ActionRefused::because(
                    __('This property is already suspended.'),
                    'property_already_suspended',
                );
            }

            $locked->forceFill([
                'status' => PropertyStatus::Suspended,
                'suspended_from_status' => $previousStatus,
                'suspended_at' => now(),
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($admin)
                ->event('property.suspended')
                ->withProperties([
                    'from' => $previousStatus->value,
                    'to' => PropertyStatus::Suspended->value,
                ])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property suspended');

            return $locked->refresh();
        });
    }
}
