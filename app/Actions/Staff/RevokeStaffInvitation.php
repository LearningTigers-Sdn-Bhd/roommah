<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;

final class RevokeStaffInvitation
{
    public function __construct(
        private RoleGuard $roleGuard,
    ) {}

    public function __invoke(User $actor, Property $property, StaffInvitation $invitation): void
    {
        DB::transaction(function () use ($actor, $property, $invitation): void {
            $locked = StaffInvitation::query()
                ->where('property_id', $property->id)
                ->with('role')
                ->lockForUpdate()
                ->find($invitation->id);

            if (! $locked instanceof StaffInvitation || ! $locked->isOpen()) {
                throw ActionRefused::because(
                    __('Only an open invitation can be cancelled.'),
                    'invitation_not_open',
                );
            }

            if (! $this->roleGuard->canAssignRole($property, $actor, $locked->role)) {
                throw ActionRefused::because(
                    __('You do not have permission to cancel an invitation for this role.'),
                    'role_assignment_refused',
                    403,
                );
            }

            $locked->forceFill(['revoked_at' => now()])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('staff.invitation-revoked')
                ->withProperties(['role' => $locked->role->name])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Staff invitation cancelled');
        });
    }
}
