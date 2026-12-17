<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\BusinessDates\MakePropertyLive;
use App\Actions\Property\CreateProperty;
use App\Actions\Property\UpdatePropertyProfile;
use App\Actions\Rates\SaveRates;
use App\Actions\Rooms\CreateRoomType;
use App\Actions\Rooms\GenerateRooms;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use Database\Seeders\DemoSeeder;

/**
 * Opens one demo hotel through the same Actions the app uses: defaults, owner, rooms, prices, go-live.
 *
 * @phpstan-import-type Hotel from DemoSeeder
 */
final class DemoHotel
{
    private const int PRICED_DAYS = 365;

    public function __construct(
        private CreateProperty $createProperty,
        private UpdatePropertyProfile $updateProfile,
        private CreateRoomType $createRoomType,
        private GenerateRooms $generateRooms,
        private SaveRates $saveRates,
        private MakePropertyLive $makeLive,
    ) {}

    /**
     * @param  Hotel  $data
     * @return array{Property, User}
     */
    public function open(User $admin, array $data): array
    {
        $property = ($this->createProperty)($admin, $data['name'], $data['type']);
        ($this->updateProfile)($admin, $property, [
            'name' => $data['name'],
            'city' => $data['city'],
            'state_code' => $data['state_code'],
        ]);
        $owner = $this->assignOwner($admin, $property, $data['owner']);

        foreach ($data['rooms'] as $type) {
            $this->addRooms($owner, $property, $type);
        }

        return [($this->makeLive)($admin, $property), $owner];
    }

    /** The admin only manages the platform, so it holds no place at the hotel. */
    public function assignOwner(User $admin, Property $property, string $email): User
    {
        $owner = User::query()->firstOrNew(['email' => $email]);
        if (! $owner->exists) {
            // The address is made up, so no emailed device code could ever arrive.
            $owner->forceFill([
                'name' => $property->name.' Owner',
                'password' => config('platform.demo_staff_password') ?: config('platform.demo_admin.password'),
                'email_verified_at' => now(),
                'email_device_check' => false,
            ])->save();
        }
        $owner->memberships()->firstOrCreate(['property_id' => $property->id]);
        $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Owner)->firstOrFail();
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($property->id);

        try {
            $owner->unsetRelation('roles')->unsetRelation('permissions')->assignRole($role);
            $admin->unsetRelation('roles')->unsetRelation('permissions')->syncRoles([]);
            $admin->memberships()->where('property_id', $property->id)->delete();
        } finally {
            setPermissionsTeamId($previous);
            $owner->unsetRelation('roles')->unsetRelation('permissions');
            $admin->unsetRelation('roles')->unsetRelation('permissions');
        }

        return $owner;
    }

    /**
     * @param  array{name: string, adults: int, price: string, numbers: list<string>}  $data
     */
    private function addRooms(User $admin, Property $property, array $data): void
    {
        $type = ($this->createRoomType)($property, $admin, [
            'name' => $data['name'],
            'sell_unit' => SellUnit::Room->value,
            'max_adults' => $data['adults'],
            'max_children' => 2,
            'base_occupancy' => $data['adults'],
        ]);
        ($this->generateRooms)($property, $admin, $type, null, array_map(
            static fn (string $number): array => ['number' => $number, 'group' => null],
            $data['numbers'],
        ));

        $day = ['amount' => $data['price'], 'hours' => [], 'occupancy' => []];
        ($this->saveRates)(
            $admin,
            $type->ratePlans()->firstOrFail(),
            now()->subDay()->toDateString(),
            now()->addDays(self::PRICED_DAYS)->toDateString(),
            [['room_type_id' => $type->id, 'days' => array_fill(1, 7, $day)]],
        );
    }
}
