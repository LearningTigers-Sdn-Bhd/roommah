<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use App\Services\Staff\PropertyOwners;
use Illuminate\Support\Facades\DB;

final class ReactivateStaff
{
    public function __construct(
        private PropertyOwners $owners,
    ) {}

    public function __invoke(User $actor, Property $property, User $staff): void
    {
        DB::transaction(function () use ($actor, $property, $staff): void {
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
}
