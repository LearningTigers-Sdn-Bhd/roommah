<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use Carbon\CarbonImmutable;

/**
 * Creates the reservation units the report tests list, through the front desk helper so the money, guest and night
 * rules stay the same as the rest of the suite.
 */
final class ReportsTestHelper
{
    /**
     * @return array{property: Property, units: list<ReservationUnit>}
     */
    public static function propertyWithArrivals(int $count = 1, string $date = '2026-06-10', string $nightlyRate = '200.00'): array
    {
        $context = FrontDeskTestHelper::setupProperty($date);
        $units = [];

        for ($index = 0; $index < $count; $index++) {
            $created = FrontDeskTestHelper::createOvernightUnit(
                property: $context['property'],
                roomType: $context['roomType'],
                ratePlan: $context['ratePlan'],
                source: $context['source'],
                arrival: $date,
                departure: CarbonImmutable::parse($date)->addDays(2)->toDateString(),
                room: $index === 0 ? $context['room101'] : null,
                status: UnitStatus::Confirmed,
                nightlyRate: $nightlyRate,
            );
            $units[] = $created['unit'];
        }

        return ['property' => $context['property'], 'units' => $units];
    }

    /**
     * @return array{property: Property, room: Room}
     */
    public static function propertyWithRoom(string $date = '2026-06-10'): array
    {
        $context = FrontDeskTestHelper::setupProperty($date);

        return ['property' => $context['property'], 'room' => $context['room101']];
    }
}
