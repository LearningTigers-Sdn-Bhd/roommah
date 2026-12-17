<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Services\Staff\PropertyOwners;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InviteFirstOwner
{
    public function __construct(
        private PropertyOwners $owners,
        private IssueStaffInvitation $issueInvitation,
    ) {}

    /**
     * Invite the first Owner of a property. Any earlier Owner invitation stops
     * working, so this also resends it or corrects a wrong email address.
     */
    public function __invoke(User $admin, Property $property, string $email, bool $onboardingReminder = false, ?string $ownerName = null): StaffInvitation
    {
        $normalizedEmail = Str::lower(trim($email));

        return DB::transaction(function () use ($admin, $property, $normalizedEmail, $onboardingReminder, $ownerName): StaffInvitation {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $ownerRole = Role::query()
                ->where('property_id', $property->id)
                ->where('default_role', DefaultRoleEnum::Owner)
                ->firstOrFail();

            // Revoking locks the rows, so it waits for an acceptance in progress.
            // The Owner check must come after it.
            $property->staffInvitations()
                ->open()
                ->where(static fn (Builder $query): Builder => $query
                    ->where('role_id', $ownerRole->id)
                    ->orWhere('email', $normalizedEmail))
                ->update(['revoked_at' => now()]);

            if ($this->owners->hasActiveOwner($property)) {
                throw ActionRefused::because(
                    __('This property already has an Owner. The Owner invites other staff.'),
                    'property_has_owner',
                );
            }

            if (User::query()->whereRaw('lower(email) = ?', [$normalizedEmail])->exists()) {
                throw ActionRefused::because(
                    __('An account with that owner email already exists. Use another email address.'),
                    'email_already_registered',
                );
            }

            return ($this->issueInvitation)($property, $admin, $normalizedEmail, $ownerRole, $onboardingReminder ? ['initial_owner' => true, 'onboarding_reminder' => true] : ['initial_owner' => true], $ownerName);
        });
    }
}
