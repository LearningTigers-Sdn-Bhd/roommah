<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use App\Services\Staff\PropertyOwners;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;

final class ReactivateStaff
{
    public function __construct(
        private PropertyOwners $owners,
        private RoleGuard $roleGuard,
    ) {}

    public function __invoke(User $actor, Property $property, User $staff): void
    {
        DB::transaction(function () use ($actor, $property, $staff): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            $membership = PropertyMembership::query()
                ->where('property_id', $property->id)
                ->where('user_id', $staff->id)
                ->lockForUpdate()
                ->first();

            if (! $membership instanceof PropertyMembership || $membership->isActive()) {
                throw ActionRefused::because(
                    __('That staff member is not deactivated at this property.'),
                    'staff_not_deactivated',
                );
            }

            if ($this->owners->isOwner($property, $staff) && ! $this->owners->isOwner($property, $actor)) {
                throw ActionRefused::because(
                    __('Only an Owner can reactivate another Owner.'),
                    'owner_required',
                    403,
                );
            }

            if (! $this->roleGuard->canManageStaff($property, $actor, $staff)) {
                throw ActionRefused::because(
                    __('You cannot reactivate staff who hold permissions that you do not hold yourself.'),
                    'staff_outranks_actor',
                    403,
                );
            }

            if ($this->worksOnlyOutsideGroup($locked, $staff)) {
                throw ActionRefused::because(
                    __('This staff member now works at a property outside your group. Ask them to leave it first.'),
                    'staff_not_in_group',
                );
            }

            $membership->forceFill(['deactivated_at' => null])->save();

            User::query()
                ->whereKey($staff->id)
                ->lockForUpdate()
                ->firstOrFail()
                ->forceFill(['deactivated_at' => null])
                ->save();

            activity()
                ->performedOn($staff)
                ->causedBy($actor)
                ->event('staff.reactivated')
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Staff reactivated');
        });
    }

    /**
     * Staff may only hold two active memberships when both properties are in one group.
     */
    private function worksOnlyOutsideGroup(Property $property, User $staff): bool
    {
        $groupIds = Property::query()
            ->whereIn('id', PropertyMembership::query()
                ->where('user_id', $staff->id)
                ->active()
                ->select('property_id'))
            ->pluck('property_group_id');

        return $groupIds->isNotEmpty()
            && ($property->property_group_id === null || ! $groupIds->contains($property->property_group_id));
    }
}
