<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AddPropertyToGroup
{
    public function __invoke(User $admin, PropertyGroup $group, Property $property): void
    {
        DB::transaction(function () use ($admin, $group, $property): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($locked->property_group_id !== null) {
                throw ActionRefused::because(
                    __('This property already belongs to a group. Remove it from its current group first.'),
                    'property_already_in_group',
                );
            }

            $locked->forceFill(['property_group_id' => $group->id])->save();

            activity()
                ->performedOn($group)
                ->causedBy($admin)
                ->event('property-group.property-added')
                ->withProperties(['property_code' => $locked->code])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property added to group');
        });
    }
}
