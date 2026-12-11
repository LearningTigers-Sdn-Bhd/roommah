<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class ResendStaffInvitation
{
    public function __construct(
        private RoleGuard $roleGuard,
    ) {}

    public function __invoke(User $actor, Property $property, StaffInvitation $invitation): StaffInvitation
    {
        $token = Str::random(48);

        $updated = DB::transaction(function () use ($actor, $property, $invitation, $token): StaffInvitation {
            $locked = StaffInvitation::query()
                ->where('property_id', $property->id)
                ->with('role')
                ->lockForUpdate()
                ->find($invitation->id);

            if (! $locked instanceof StaffInvitation || ! $locked->isOpen()) {
                throw ActionRefused::because(
                    __('Only an open invitation can be resent.'),
                    'invitation_not_open',
                );
            }

            if (! $this->roleGuard->canAssignRole($property, $actor, $locked->role)) {
                throw ActionRefused::because(
                    __('You do not have permission to resend an invitation for this role.'),
                    'role_assignment_refused',
                    403,
                );
            }

            $locked->forceFill([
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(StaffInvitation::VALID_HOURS),
                'last_sent_at' => now(),
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('staff.invitation-resent')
                ->withProperties(['role' => $locked->role->name])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Staff invitation resent');

            return $locked->refresh();
        });

        Notification::route('mail', $updated->email)
            ->notify(new StaffInvitationNotification($updated->load(['property', 'role']), $token));

        return $updated;
    }
}
