<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Property\SeedPropertyDefaults;
use App\Actions\Staff\SeedDefaultRoles;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use Spatie\Permission\Models\Permission;

/**
 * A property with the rooms permissions, an owner and a staff member who may only view.
 */
final class RoomTestHelper
{
    /**
     * A property with the default roles only. The catalogue defaults and business dates are not
     * related to rooms, and seeding them for every room test pushed the whole suite to the
     * 128 MB memory limit.
     */
    public static function property(): Property
    {
        $property = Property::factory()->create();

        app(SeedPropertyDefaults::class)($property);
        app(SeedDefaultRoles::class)($property);

        return $property->refresh();
    }

    public static function owner(Property $property): User
    {
        return PropertyTestHelper::addStaff($property);
    }

    /**
     * A staff member with `rooms.view` only, so every write answers 403.
     */
    public static function viewer(Property $property): User
    {
        $role = Role::query()->create([
            'property_id' => $property->id,
            'name' => 'Room viewer',
            'guard_name' => 'web',
        ]);
        $role->permissions()->attach(
            Permission::query()->where('name', PermissionEnum::RoomsView->value)->sole()->id,
        );

        return PropertyTestHelper::addStaff($property, $role);
    }

    /**
     * A staff member of a default role that has no rooms permission at all.
     */
    public static function frontDesk(Property $property): User
    {
        return PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    }
}
