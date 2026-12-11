<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Catalogues\SeedCatalogueDefaults;
use App\Actions\Property\SeedPropertyDefaults;
use App\Actions\Staff\SeedDefaultRoles;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\User;

final class PropertyTestHelper
{
    public static function createProperty(bool $live = false): Property
    {
        $factory = Property::factory();
        $property = $live ? $factory->live()->create() : $factory->create();

        app(SeedPropertyDefaults::class)($property);
        app(SeedDefaultRoles::class)($property);
        app(SeedCatalogueDefaults::class)($property);

        return $property->refresh();
    }

    public static function addStaff(
        Property $property,
        DefaultRoleEnum|Role $role = DefaultRoleEnum::Owner,
        ?User $user = null,
    ): User {
        $user ??= User::factory()->create();

        PropertyMembership::query()->firstOrCreate([
            'property_id' => $property->id,
            'user_id' => $user->id,
        ]);

        $roleModel = $role instanceof Role
            ? $role
            : Role::query()
                ->where('property_id', $property->id)
                ->where('default_role', $role)
                ->firstOrFail();

        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($property->id);

        try {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $user->syncRoles($roleModel);
        } finally {
            setPermissionsTeamId($previousTeam);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }

        return $user;
    }
}
