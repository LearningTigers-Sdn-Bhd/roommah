<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;

final class AssignOwnerRole
{
    public function __invoke(Property $property, User $user): void
    {
        $ownerRole = Role::query()
            ->where('property_id', $property->id)
            ->where('default_role', DefaultRoleEnum::Owner)
            ->firstOrFail();

        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($property->id);

        try {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $user->assignRole($ownerRole);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
