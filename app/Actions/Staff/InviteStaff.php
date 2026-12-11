<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InviteStaff
{
    public function __construct(
        private RoleGuard $roleGuard,
        private IssueStaffInvitation $issueInvitation,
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

        return DB::transaction(function () use ($property, $inviter, $normalizedEmail, $role): StaffInvitation {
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

            return ($this->issueInvitation)($property, $inviter, $normalizedEmail, $role);
        });
    }
}
