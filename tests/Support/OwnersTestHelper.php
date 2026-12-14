<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Features\UnitOwners;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Channels\OtaChannel;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerUser;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * A live property with unit owners switched on, a staff owner and a few rooms that sell whole.
 */
final class OwnersTestHelper
{
    /**
     * @return array{property: Property, staff: User, rooms: list<Room>}
     */
    public static function world(int $rooms = 3, bool $featureOn = true): array
    {
        $property = PropertyTestHelper::createProperty(live: true);

        if ($featureOn) {
            Feature::for($property)->activate(UnitOwners::class);
        }

        $type = RoomType::factory()->for($property)->create(['name' => 'Suite', 'sell_unit' => SellUnit::Room]);
        $list = [];

        for ($index = 1; $index <= $rooms; $index++) {
            $list[] = Room::factory()->for($property)->for($type)->create(['number' => 'A-'.$index, 'position' => $index]);
        }

        return ['property' => $property, 'staff' => PropertyTestHelper::addStaff($property), 'rooms' => $list];
    }

    public static function owner(Property $property, string $name = 'Aisha Rahman'): UnitOwner
    {
        return UnitOwner::factory()->for($property)->create(['name' => $name]);
    }

    public static function contract(Property $property, UnitOwner $owner, Room $room, string $from = '2026-01-01', ?string $to = null, string $share = '70.00'): RoomOwnerContract
    {
        return RoomOwnerContract::factory()->create([
            'property_id' => $property->id,
            'room_id' => $room->id,
            'unit_owner_id' => $owner->id,
            'starts_on' => $from,
            'ends_on' => $to,
            'owner_share_percent' => $share,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function individual(string $name = 'Aisha Rahman', ?string $loginEmail = null): array
    {
        return [
            'kind' => 'individual',
            'name' => $name,
            'identity_number' => '900101-14-5555',
            'gender' => 'female',
            'phone' => '+60123456789',
            'email' => 'aisha@example.test',
            'address' => '12 Jalan Bukit, Kuala Lumpur',
            'login_email' => $loginEmail,
        ];
    }

    /**
     * Books a room for consecutive nights through the same helper the front desk tests use, so the stored nightly
     * amounts and statuses are the real ones.
     */
    public static function night(
        Property $property,
        Room $room,
        string $arrival,
        string $departure,
        string $rate = '200.00',
        UnitStatus $status = UnitStatus::Confirmed,
        ?BookingSource $source = null,
    ): ReservationUnit {
        $source ??= BookingSource::query()->where('property_id', $property->id)->where('type', BookingSourceType::Direct->value)->first()
            ?? BookingSource::factory()->for($property)->create(['type' => BookingSourceType::Direct, 'name' => 'Direct']);
        $ratePlan = RatePlan::query()->where('property_id', $property->id)->first() ?? RatePlan::factory()->for($property)->create();

        // A checked-out unit needs both stay timestamps, so it is created confirmed and moved in one update.
        $unit = FrontDeskTestHelper::createOvernightUnit(
            property: $property,
            roomType: $room->roomType,
            ratePlan: $ratePlan,
            source: $source,
            arrival: $arrival,
            departure: $departure,
            room: $room,
            status: $status === UnitStatus::CheckedOut ? UnitStatus::Confirmed : $status,
            nightlyRate: $rate,
        )['unit'];

        if ($status === UnitStatus::CheckedOut) {
            DB::table('reservation_units')->where('id', $unit->id)->update([
                'status' => UnitStatus::CheckedOut->value,
                'checked_in_at' => now(),
                'checked_out_at' => now(),
            ]);
        }

        return $unit->refresh();
    }

    /**
     * Opens the property's business date, which decides which months are completed.
     */
    public static function openDate(Property $property, string $date): BusinessDate
    {
        return BusinessDate::factory()->for($property)->create(['date' => $date]);
    }

    public static function otaSource(Property $property, string $commission = '15.00', string $name = 'Airbnb'): BookingSource
    {
        return BookingSource::factory()->for($property)->create([
            'type' => BookingSourceType::Ota,
            'name' => $name,
            'ota_channel_id' => OtaChannel::factory()->create()->id,
            'ota_commission_percent' => $commission,
        ]);
    }

    /**
     * An owner login with an active link to the owner at the property.
     *
     * @return array{user: User, link: UnitOwnerUser}
     */
    public static function login(Property $property, UnitOwner $owner, string $email = 'owner@example.test'): array
    {
        $user = User::factory()->unitOwner()->create(['email' => $email]);
        $link = UnitOwnerUser::factory()->create([
            'property_id' => $property->id,
            'unit_owner_id' => $owner->id,
            'user_id' => $user->id,
            'email' => $email,
            'status' => UnitOwnerLinkStatus::Active,
        ]);

        return ['user' => $user, 'link' => $link];
    }
}
