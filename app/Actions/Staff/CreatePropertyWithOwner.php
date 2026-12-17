<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Actions\Property\CreateProperty;
use App\Enums\Property\PropertyType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Features\UnitOwners;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

final class CreatePropertyWithOwner
{
    public function __construct(
        private CreateProperty $createProperty,
        private InviteFirstOwner $inviteFirstOwner,
    ) {}

    /**
     * Create the first owner directly or issue a single-use invitation.
     */
    public function __invoke(
        User $admin,
        string $name,
        PropertyType $type,
        string $ownerEmail,
        string $countryCode = 'MY',
        bool $unitOwners = false,
        ?string $ownerName = null,
        #[\SensitiveParameter] ?string $initialPassword = null,
    ): Property {
        return DB::transaction(function () use ($admin, $name, $type, $ownerEmail, $countryCode, $unitOwners, $ownerName, $initialPassword): Property {
            $property = ($this->createProperty)($admin, $name, $type, $countryCode);

            if ($initialPassword === null) {
                ($this->inviteFirstOwner)($admin, $property, $ownerEmail, ownerName: $ownerName);
            } else {
                $this->prepareOwner($admin, $property, (string) $ownerName, $ownerEmail, $initialPassword);
            }
            if ($unitOwners) {
                Feature::for($property)->activate(UnitOwners::class);
            }

            return $property;
        });
    }

    private function prepareOwner(User $admin, Property $property, string $name, string $email, #[\SensitiveParameter] string $password): void
    {
        $email = Str::lower(trim($email));
        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ActionRefused::because(__('An account with that owner email already exists. Use another email address.'), 'email_already_registered');
        }

        $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Owner)->sole();
        $owner = new User(['name' => trim($name), 'email' => $email, 'password' => Hash::make($password)]);
        $owner->initial_password_expires_at = now()->addHours(StaffInvitation::VALID_HOURS);
        $owner->save();
        $owner->memberships()->create(['property_id' => $property->id]);
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($property->id);
        try {
            $owner->assignRole($role);
        } finally {
            setPermissionsTeamId($previous);
            $owner->unsetRelation('roles')->unsetRelation('permissions');
        }

        activity()->performedOn($owner)->causedBy($admin)->event('owner.account-created')
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })->log('Owner account created');
    }
}
