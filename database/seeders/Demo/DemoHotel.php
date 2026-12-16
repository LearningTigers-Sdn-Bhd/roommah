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
     */
    public function open(User $admin, array $data): Property
    {
        $property = ($this->createProperty)($admin, $data['name'], $data['type']);
        ($this->updateProfile)($admin, $property, [
            'name' => $data['name'],
            'city' => $data['city'],
            'state_code' => $data['state_code'],
        ]);
        $this->makeOwner($admin, $property);

        foreach ($data['rooms'] as $type) {
            $this->addRooms($admin, $property, $type);
        }

        return ($this->makeLive)($admin, $property);
    }

    private function makeOwner(User $admin, Property $property): void
    {
        $admin->memberships()->create(['property_id' => $property->id]);
        $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Owner)->firstOrFail();
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($property->id);

        try {
            $admin->unsetRelation('roles')->unsetRelation('permissions');
            $admin->assignRole($role);
        } finally {
            setPermissionsTeamId($previous);
            $admin->unsetRelation('roles')->unsetRelation('permissions');
        }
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
