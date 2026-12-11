<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class InviteStaff
{
    public function __construct(
        private RoleGuard $roleGuard,
    ) {}

    public function __invoke(Property $property, User $inviter, string $email, Role $role): StaffInvitation
    {
        if (! $this->roleGuard->canAssignRole($property, $inviter, $role)) {
            throw ActionRefused::because(
                __('You do not have permission to assign this role.'),
                'role_assignment_refused',
                403,
            );
        }

        $normalizedEmail = Str::lower(trim($email));
        $token = Str::random(48);

        $invitation = DB::transaction(function () use ($property, $inviter, $normalizedEmail, $role, $token): StaffInvitation {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            if (User::query()->whereRaw('lower(email) = ?', [$normalizedEmail])->exists()) {
                throw ActionRefused::because(
                    __('An account with that email address already exists.'),
                    'email_already_registered',
                );
            }

            if ($property->staffInvitations()->open()->where('email', $normalizedEmail)->exists()) {
                throw ActionRefused::because(
                    __('There is already an open invitation for that email address at this property.'),
                    'invitation_already_open',
                );
            }

            $invitation = $property->staffInvitations()->create([
                'email' => $normalizedEmail,
                'role_id' => $role->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(StaffInvitation::VALID_HOURS),
                'last_sent_at' => now(),
                'invited_by' => $inviter->id,
            ]);

            activity()
                ->performedOn($invitation)
                ->causedBy($inviter)
                ->event('staff.invited')
                ->withProperties(['role' => $role->name])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Staff invited');

            return $invitation;
        });

        Notification::route('mail', $invitation->email)
            ->notify(new StaffInvitationNotification($invitation->load(['property', 'role']), $token));

        return $invitation;
    }
}
