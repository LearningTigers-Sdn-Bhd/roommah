<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Saves one invitation and emails its link. Callers check permission and the email first.
 */
final class IssueStaffInvitation
{
    /**
     * @param  array<string, bool>  $logProperties
     */
    public function __invoke(
        Property $property,
        User $inviter,
        string $email,
        Role $role,
        array $logProperties = [],
        ?string $recipientName = null,
    ): StaffInvitation {
        return DB::transaction(function () use ($property, $inviter, $email, $role, $logProperties, $recipientName): StaffInvitation {
            $token = Str::random(48);

            $invitation = $property->staffInvitations()->create([
                'email' => Str::lower(trim($email)),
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
                ->withProperties(['role' => $role->name, ...$logProperties])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Staff invited');

            // The notification waits for the outer commit before it is queued.
            Notification::route('mail', $invitation->email)
                ->notify(new StaffInvitationNotification($invitation->load(['property', 'role']), $token, $recipientName));

            return $invitation;
        });
    }
}
