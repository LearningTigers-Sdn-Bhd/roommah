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
use Illuminate\Support\Str;

final class DeactivateStaff
{
    public function __construct(
        private PropertyOwners $owners,
        private RoleGuard $roleGuard,
    ) {}

    public function __invoke(User $actor, Property $property, User $staff): void
    {
        if ($actor->is($staff)) {
            throw ActionRefused::because(
                __('You cannot deactivate your own access.'),
                'cannot_deactivate_self',
                403,
            );
        }

        DB::transaction(function () use ($actor, $property, $staff): void {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $membership = PropertyMembership::query()
                ->where('property_id', $property->id)
                ->where('user_id', $staff->id)
                ->lockForUpdate()
                ->first();

            if (! $membership instanceof PropertyMembership || ! $membership->isActive()) {
                throw ActionRefused::because(
                    __('That staff member is not active at this property.'),
                    'staff_not_active',
                );
            }

            if ($this->owners->isOwner($property, $staff)) {
                if (! $this->owners->isOwner($property, $actor)) {
                    throw ActionRefused::because(
                        __('Only an Owner can deactivate another Owner.'),
                        'owner_required',
                        403,
                    );
                }

                if (! $this->owners->hasActiveOwnerOtherThan($property, $staff)) {
                    throw ActionRefused::because(
                        __('A property must keep at least one active Owner. Assign another Owner first.'),
                        'last_owner_protected',
                    );
                }
            }

            if (! $this->roleGuard->canManageStaff($property, $actor, $staff)) {
                throw ActionRefused::because(
                    __('You cannot deactivate staff who hold permissions that you do not hold yourself.'),
                    'staff_outranks_actor',
                    403,
                );
            }

            $membership->forceFill(['deactivated_at' => now()])->save();

            $hasOtherActiveMembership = PropertyMembership::query()
                ->where('user_id', $staff->id)
                ->active()
                ->exists();

            if (! $hasOtherActiveMembership) {
                User::query()
                    ->whereKey($staff->id)
                    ->lockForUpdate()
                    ->firstOrFail()
                    ->forceFill([
                        'deactivated_at' => now(),
                        'remember_token' => Str::random(60),
                    ])
                    ->save();
            }

            activity()
                ->performedOn($staff)
                ->causedBy($actor)
                ->event('staff.deactivated')
                ->withProperties(['account_deactivated' => ! $hasOtherActiveMembership])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Staff deactivated');
        });
    }
}
