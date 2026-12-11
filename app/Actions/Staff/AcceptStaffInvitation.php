<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Events\Staff\StaffInvitationAccepted;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AcceptStaffInvitation
{
    /**
     * Accept an invitation by raw token. The email always comes from the invitation,
     * never from the request form. Row is locked so a token can only be used once.
     */
    public function __invoke(string $token, string $name, string $password): User
    {
        $hash = hash('sha256', $token);

        return DB::transaction(function () use ($hash, $name, $password): User {
            $invitation = StaffInvitation::query()
                ->where('token_hash', $hash)
                ->with(['role', 'property'])
                ->lockForUpdate()
                ->first();

            if (! $invitation instanceof StaffInvitation || ! $invitation->isUsable()) {
                throw ActionRefused::because(
                    __('This invitation link is invalid or has expired. Ask your property manager for a new invitation.'),
                    'invitation_unavailable',
                );
            }

            if (User::query()->whereRaw('lower(email) = ?', [$invitation->email])->exists()) {
                throw ActionRefused::because(
                    __('This invitation link is invalid or has expired. Ask your property manager for a new invitation.'),
                    'invitation_unavailable',
                );
            }

            $user = new User([
                'name' => trim($name),
                'email' => $invitation->email,
                'password' => $password,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $user->memberships()->create([
                'property_id' => $invitation->property_id,
            ]);

            $previousTeamId = getPermissionsTeamId();
            setPermissionsTeamId($invitation->property_id);

            try {
                $user->unsetRelation('roles')->unsetRelation('permissions');
                $user->assignRole($invitation->role);
            } finally {
                setPermissionsTeamId($previousTeamId);
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }

            $invitation->forceFill(['accepted_at' => now()])->save();

            activity()
                ->performedOn($invitation)
                ->causedBy($user)
                ->event('staff.invitation-accepted')
                ->withProperties(['role' => $invitation->role->name])
                ->tap(function (Activity $activity) use ($invitation): void {
                    $activity->property_id = $invitation->property_id;
                })
                ->log('Staff invitation accepted');

            StaffInvitationAccepted::dispatch($invitation->property, $user, $invitation->role);

            return $user;
        });
    }
}
