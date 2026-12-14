<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;

final class FrontDeskTestHelper
{
    /**
     * @return array{
     *     property: Property,
     *     businessDate: BusinessDate,
     *     roomGroup: RoomGroup,
     *     roomType: RoomType,
     *     room101: Room,
     *     room102: Room,
     *     ratePlan: RatePlan,
     *     source: BookingSource,
     *     walkInSource: BookingSource,
     *     cashMethod: PaymentMethod,
     *     cardMethod: PaymentMethod,
     * }
     */
    public static function setupProperty(string $businessDate = '2026-06-10', bool $autoAssign = true, string $deposit = '0.00'): array
    {
        $property = PropertyTestHelper::createProperty(live: true);
        $property->settings->update([
            'auto_assign_rooms' => $autoAssign,
            'security_deposit_amount' => $deposit,
            'time_zone' => 'Asia/Kuala_Lumpur',
        ]);

        $bd = BusinessDate::factory()->for($property)->create([
            'date' => $businessDate,
            'status' => BusinessDateStatus::Open,
            'opened_at' => CarbonImmutable::parse($businessDate.' 00:05:00', 'UTC'),
        ]);

        $roomGroup = RoomGroup::factory()->for($property)->create(['name' => 'Wing A', 'position' => 1]);
        $roomType = RoomType::factory()->for($property)->create([
            'name' => 'Deluxe',
            'sell_unit' => SellUnit::Room,
            'max_adults' => 2,
            'max_children' => 1,
        ]);

        $room101 = Room::factory()->for($property)->for($roomType)->create([
            'room_group_id' => $roomGroup->id,
            'number' => '101',
            'position' => 1,
        ]);
        $room102 = Room::factory()->for($property)->for($roomType)->create([
            'room_group_id' => $roomGroup->id,
            'number' => '102',
            'position' => 2,
        ]);

        RoomStatus::query()->updateOrCreate(['room_id' => $room101->id], ['status' => HousekeepingStatus::Clean]);
        RoomStatus::query()->updateOrCreate(['room_id' => $room102->id], ['status' => HousekeepingStatus::Clean]);

        $ratePlan = RatePlan::factory()->for($property)->create([
            'name' => 'BAR',
            'pricing_basis' => PricingBasis::PerRoom,
        ]);
        $ratePlan->roomTypes()->attach($roomType->id);

        $start = CarbonImmutable::parse($businessDate)->subDays(3);

        for ($i = 0; $i < 14; $i++) {
            Rate::factory()->for($property)->for($ratePlan)->for($roomType)->create([
                'date' => $start->addDays($i)->toDateString(),
                'amount' => '200.00',
            ]);
        }

        $source = BookingSource::query()
            ->where('property_id', $property->id)
            ->where('type', BookingSourceType::Direct->value)
            ->first()
            ?? BookingSource::factory()->for($property)->create(['name' => 'Direct', 'type' => BookingSourceType::Direct]);

        $walkInSource = BookingSource::query()
            ->where('property_id', $property->id)
            ->where('type', BookingSourceType::WalkIn->value)
            ->first()
            ?? BookingSource::factory()->for($property)->create(['name' => 'Walk-in', 'type' => BookingSourceType::WalkIn, 'is_system' => true]);

        $cashMethod = PaymentMethod::query()
            ->where('property_id', $property->id)
            ->where('type', PaymentMethodType::Cash->value)
            ->where('active', true)
            ->firstOrFail();

        $cardMethod = PaymentMethod::query()
            ->where('property_id', $property->id)
            ->where('type', PaymentMethodType::Card->value)
            ->where('active', true)
            ->first()
            ?? PaymentMethod::factory()->for($property)->create([
                'name' => 'Visa',
                'type' => PaymentMethodType::Card,
                'requires_reference' => true,
                'active' => true,
            ]);

        return [
            'property' => $property->refresh(),
            'businessDate' => $bd,
            'roomGroup' => $roomGroup,
            'roomType' => $roomType,
            'room101' => $room101,
            'room102' => $room102,
            'ratePlan' => $ratePlan,
            'source' => $source,
            'walkInSource' => $walkInSource,
            'cashMethod' => $cashMethod,
            'cardMethod' => $cardMethod,
        ];
    }

    /**
     * @return array{reservation: Reservation, unit: ReservationUnit, guest: Guest}
     */
    public static function createOvernightUnit(
        Property $property,
        RoomType $roomType,
        RatePlan $ratePlan,
        BookingSource $source,
        string $arrival,
        string $departure,
        ?Room $room = null,
        ?Bed $bed = null,
        UnitStatus $status = UnitStatus::Confirmed,
        ?string $nationality = 'MY',
        string $nightlyRate = '200.00',
    ): array {
        $guest = Guest::factory()->for($property)->create([
            'full_name' => 'Aisha Rahman',
            'nationality_code' => $nationality,
        ]);

        $reservation = Reservation::factory()->for($property)->create([
            'booker_guest_id' => $guest->id,
            'booking_source_id' => $source->id,
        ]);

        $unit = ReservationUnit::factory()->for($property)->for($reservation)->create([
            'room_type_id' => $roomType->id,
            'rate_plan_id' => $ratePlan->id,
            'stay_type' => StayType::Overnight,
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'status' => $status,
            'checked_in_at' => $status === UnitStatus::CheckedIn ? now() : null,
            'adults' => 2,
            'children' => 0,
        ]);

        UnitGuest::factory()->create([
            'reservation_unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'is_primary' => true,
        ]);

        $cursor = CarbonImmutable::parse($arrival);
        $end = CarbonImmutable::parse($departure);

        while ($cursor->lt($end)) {
            UnitNight::factory()->for($unit, 'reservationUnit')->create([
                'date' => $cursor->toDateString(),
                'room_id' => $room?->id,
                'bed_id' => $bed?->id,
                'rate_plan_id' => $ratePlan->id,
                'base_amount' => $nightlyRate,
                'amount' => $nightlyRate,
                'override_amount' => null,
            ]);
            $cursor = $cursor->addDay();
        }

        return ['reservation' => $reservation, 'unit' => $unit->refresh(), 'guest' => $guest];
    }
}
