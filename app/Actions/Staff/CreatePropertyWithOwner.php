<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Actions\Property\CreateProperty;
use App\Enums\Property\PropertyType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class CreatePropertyWithOwner
{
    public function __construct(
        private CreateProperty $createProperty,
    ) {}

    /**
     * Create a property and invite its first Owner by email (no initial passwords, SEC-01).
     */
    public function __invoke(
        User $admin,
        string $name,
        PropertyType $type,
        string $ownerEmail,
        string $countryCode = 'MY',
    ): Property {
        $normalizedEmail = Str::lower(trim($ownerEmail));
        $token = Str::random(48);

        [$property, $invitation] = DB::transaction(function () use ($admin, $name, $type, $normalizedEmail, $countryCode, $token): array {
            if (User::query()->whereRaw('lower(email) = ?', [$normalizedEmail])->exists()) {
                throw ActionRefused::because(
                    __('An account with that owner email already exists.'),
                    'email_already_registered',
                );
            }

            $property = ($this->createProperty)($admin, $name, $type, $countryCode);

            $ownerRole = Role::query()
                ->where('property_id', $property->id)
                ->where('default_role', DefaultRoleEnum::Owner)
                ->firstOrFail();

            $invitation = $property->staffInvitations()->create([
                'email' => $normalizedEmail,
                'role_id' => $ownerRole->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(StaffInvitation::VALID_HOURS),
                'last_sent_at' => now(),
                'invited_by' => $admin->id,
            ]);

            activity()
                ->performedOn($invitation)
                ->causedBy($admin)
                ->event('staff.invited')
                ->withProperties(['role' => $ownerRole->name, 'initial_owner' => true])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Initial owner invited');

            return [$property, $invitation];
        });

        Notification::route('mail', $invitation->email)
            ->notify(new StaffInvitationNotification($invitation->load(['property', 'role']), $token));

        return $property;
    }
}
