<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RemovePropertyFromGroup
{
    public function __invoke(User $admin, Property $property): void
    {
        DB::transaction(function () use ($admin, $property): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $groupId = $locked->property_group_id;

            if ($groupId === null) {
                throw ActionRefused::because(
                    __('This property is not in a group.'),
                    'property_not_in_group',
                );
            }

            if ($this->hasSharedActiveStaff($locked, $groupId)) {
                throw ActionRefused::because(
                    __('Deactivate cross-property staff access before removing this property from the group.'),
                    'group_has_shared_staff',
                );
            }

            $locked->forceFill(['property_group_id' => null])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($admin)
                ->event('property-group.property-removed')
                ->withProperties(['property_group_id' => $groupId])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property removed from group');
        });
    }

    private function hasSharedActiveStaff(Property $property, int $groupId): bool
    {
        $otherPropertyIds = Property::query()
            ->where('property_group_id', $groupId)
            ->whereKeyNot($property->id)
            ->pluck('id');

        if ($otherPropertyIds->isEmpty()) {
            return false;
        }

        $activeUserIdsHere = PropertyMembership::query()
            ->where('property_id', $property->id)
            ->active()
            ->pluck('user_id');

        if ($activeUserIdsHere->isEmpty()) {
            return false;
        }

        return PropertyMembership::query()
            ->whereIn('property_id', $otherPropertyIds)
            ->whereIn('user_id', $activeUserIdsHere)
            ->active()
            ->exists();
    }
}
