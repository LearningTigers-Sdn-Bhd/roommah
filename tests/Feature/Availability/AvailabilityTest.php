<?php

declare(strict_types=1);

use App\Actions\Availability\ClaimInventory;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\Contracts\HoldSource;
use App\Services\Availability\DayUseAvailability;
use App\Services\Availability\FreeUnits;
use App\Services\Availability\NightAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Create an overnight unit with one unit_nights row per night in [arrival, departure).
 */
function createOvernightStay(
    RoomType $roomType,
    string $arrival,
    string $departure,
    UnitStatus $status = UnitStatus::Confirmed,
    ?Room $room = null,
    ?Bed $bed = null,
    string $arrivalTime = '15:00:00',
    string $departureTime = '11:00:00',
): ReservationUnit {
    $reservation = Reservation::factory()->create(['property_id' => $roomType->property_id]);
    $ratePlan = RatePlan::factory()->create(['property_id' => $roomType->property_id]);

    $factory = ReservationUnit::factory();
    $factory = match ($status) {
        UnitStatus::CheckedIn => $factory->checkedIn(),
        UnitStatus::CheckedOut => $factory->checkedOut(),
        UnitStatus::Cancelled => $factory->cancelled(),
        UnitStatus::NoShow => $factory->noShow(),
        default => $factory,
    };

    $unit = $factory->create([
        'property_id' => $roomType->property_id,
        'reservation_id' => $reservation->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $ratePlan->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'arrival_time' => $arrivalTime,
        'departure_time' => $departureTime,
    ]);

    for ($date = CarbonImmutable::parse($arrival); $date->lt(CarbonImmutable::parse($departure)); $date = $date->addDay()) {
        UnitNight::factory()->create([
            'reservation_unit_id' => $unit->id,
            'date' => $date->toDateString(),
            'rate_plan_id' => $ratePlan->id,
            'room_id' => $room?->id,
            'bed_id' => $bed?->id,
        ]);
    }

    return $unit;
}

test('overnight availability is arrival-inclusive, departure-exclusive, and counts blocks and unassigned demand', function (): void {
    $property = Property::factory()->create();
    $roomType = RoomType::factory()->for($property)->create();
    $rooms = Room::factory()->count(3)->for($property)->create(['room_type_id' => $roomType->id]);
    Room::factory()->archived()->for($property)->create(['room_type_id' => $roomType->id]);

    // Open block on 11-03..11-04 (both ends included).
    RoomBlock::factory()->create([
        'property_id' => $property->id,
        'room_id' => $rooms[0]->id,
        'starts_on' => '2026-11-03',
        'ends_on' => '2026-11-04',
    ]);
    // Completed block does not count.
    RoomBlock::factory()->create([
        'property_id' => $property->id,
        'room_id' => $rooms[1]->id,
        'starts_on' => '2026-11-02',
        'ends_on' => '2026-11-05',
        'completed_at' => now(),
    ]);

    // Unassigned confirmed stay for 11-02..11-04 (nights 02, 03; departure 04 is free).
    createOvernightStay($roomType, '2026-11-02', '2026-11-04', UnitStatus::Confirmed);
    // Checked-in and checked-out hold inventory; cancelled and no-show release it.
    createOvernightStay($roomType, '2026-11-02', '2026-11-03', UnitStatus::CheckedIn);
    createOvernightStay($roomType, '2026-11-02', '2026-11-03', UnitStatus::CheckedOut);
    createOvernightStay($roomType, '2026-11-02', '2026-11-03', UnitStatus::Cancelled);
    createOvernightStay($roomType, '2026-11-02', '2026-11-03', UnitStatus::NoShow);

    $service = app(AvailabilityService::class);
    $nights = $service->nights($roomType, Date::parse('2026-11-02'), Date::parse('2026-11-06'));

    expect($nights)->toHaveCount(4)
        ->and(array_map(static fn (NightAvailability $n): int => $n->available, $nights))->toBe([0, 1, 2, 3])
        ->and($service->availableForStay($roomType, Date::parse('2026-11-02'), Date::parse('2026-11-06')))->toBe(0)
        ->and($service->availableForStay($roomType, Date::parse('2026-11-04'), Date::parse('2026-11-06')))->toBe(2)
        ->and($service->nights($roomType, Date::parse('2026-11-05'), Date::parse('2026-11-05')))->toBe([])
        ->and($service->availableForStay($roomType, Date::parse('2026-11-06'), Date::parse('2026-11-05')))->toBe(0);
});

test('bed room types count active beds, whole-room and bed blocks, and whole-room buyout conflicts', function (): void {
    $property = Property::factory()->create();
    $dormType = RoomType::factory()->for($property)->bed()->create();
    $dormA = Room::factory()->for($property)->create(['room_type_id' => $dormType->id, 'number' => 'D1']);
    $dormB = Room::factory()->for($property)->create(['room_type_id' => $dormType->id, 'number' => 'D2']);
    $bedsA = Bed::factory()->count(4)->create(['room_id' => $dormA->id]);
    $bedsB = Bed::factory()->count(2)->create(['room_id' => $dormB->id]);
    Bed::factory()->archived()->create(['room_id' => $dormA->id]);

    // Whole-room block on D1 for 11-03 removes all 4 active beds of D1.
    RoomBlock::factory()->create([
        'property_id' => $property->id,
        'room_id' => $dormA->id,
        'starts_on' => '2026-11-03',
        'ends_on' => '2026-11-03',
    ]);
    // Single bed block on D2 bed 0 for 11-02 removes 1 bed.
    RoomBlock::factory()->create([
        'property_id' => $property->id,
        'room_id' => $dormB->id,
        'bed_id' => $bedsB[0]->id,
        'starts_on' => '2026-11-02',
        'ends_on' => '2026-11-02',
    ]);
    // Bed booking on D1 bed 0 on 11-04 prevents whole-dorm buyout of D1 on 11-04.
    createOvernightStay($dormType, '2026-11-04', '2026-11-05', UnitStatus::Confirmed, bed: $bedsA[0]);

    $availability = app(AvailabilityService::class);
    $nights = $availability->nights($dormType, Date::parse('2026-11-02'), Date::parse('2026-11-05'));

    expect(array_map(static fn (NightAvailability $n): int => $n->available, $nights))->toBe([5, 2, 5]);

    $freeUnits = app(FreeUnits::class);
    $wholeOn04 = $freeUnits->wholeRooms($dormType, Date::parse('2026-11-04'), Date::parse('2026-11-05'));
    expect(array_map(static fn ($w): int => $w->roomId, $wholeOn04))->toBe([$dormB->id]);

    // Whole-room assignment on D2 on 11-05 marks all its beds taken in FreeUnits.
    createOvernightStay($dormType, '2026-11-05', '2026-11-06', UnitStatus::Confirmed, room: $dormB);
    $freeOn05 = $freeUnits->forStay($dormType, Date::parse('2026-11-05'), Date::parse('2026-11-06'));
    expect($freeOn05)->toHaveCount(4)
        ->and($availability->availableForStay($dormType, Date::parse('2026-11-05'), Date::parse('2026-11-06')))->toBe(4);
});

test('day use availability enforces time boundaries, overnight overlaps, blocks, and early vacate', function (): void {
    $property = Property::factory()->create();
    $roomType = RoomType::factory()->for($property)->create();
    $room1 = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '101']);
    $room2 = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '102']);
    $date = CarbonImmutable::parse('2026-11-10');

    // Room 101 has overnight guest leaving at 11:00 and another arriving at 15:00.
    createOvernightStay($roomType, '2026-11-09', '2026-11-10', room: $room1, departureTime: '11:00:00');
    createOvernightStay($roomType, '2026-11-10', '2026-11-11', room: $room1, arrivalTime: '15:00:00');

    // Room 102 has a day use from 10:00 to 14:00.
    $dayUnit = ReservationUnit::factory()->dayUse('2026-11-10')->create([
        'property_id' => $property->id,
        'room_type_id' => $roomType->id,
    ]);
    $dayUse = UnitDayUse::factory()->create([
        'reservation_unit_id' => $dayUnit->id,
        'date' => '2026-11-10',
        'room_id' => $room2->id,
        'starts_at' => '10:00:00',
        'ends_at' => '14:00:00',
        'hours' => 4,
    ]);

    $dayUseAvailability = app(DayUseAvailability::class);

    // 11:00..15:00 fits cleanly in room 101 between departure and arrival, while room 102 overlaps.
    expect($dayUseAvailability->isFree($roomType, $room1->id, $date, '11:00', '15:00'))->toBeTrue()
        ->and($dayUseAvailability->isFree($roomType, $room1->id, $date, '10:00', '14:00'))->toBeFalse()
        ->and($dayUseAvailability->isFree($roomType, $room1->id, $date, '12:00', '16:00'))->toBeFalse()
        ->and($dayUseAvailability->isFree($roomType, $room2->id, $date, '12:00', '15:00'))->toBeFalse()
        ->and($dayUseAvailability->isFree($roomType, $room2->id, $date, '14:00', '17:00'))->toBeTrue()
        ->and($dayUseAvailability->hasLiveBlockBetween($property->id, $room2->id, $date, '12:00', '13:00'))->toBeTrue();

    // Vacating early at 12:00 frees room 102 from 12:00 onward.
    $dayUse->forceFill(['vacated_at' => '12:00:00'])->save();
    expect($dayUseAvailability->isFree($roomType, $room2->id, $date, '12:00', '15:00'))->toBeTrue();

    // Day use never changes overnight availability.
    $night = app(AvailabilityService::class)->nights($roomType, $date, $date->addDay())[0];
    expect($night->booked)->toBe(1)->and($night->available)->toBe(1);

    // Bed room types return no day use rooms.
    $dormType = RoomType::factory()->for($property)->bed()->create();
    expect($dormType->sell_unit)->toBe(SellUnit::Bed)
        ->and($dayUseAvailability->freeRooms($dormType, $date, '10:00', '14:00'))->toBe([]);
});

test('occupancy sources plug in holds cleanly and isolate properties', function (): void {
    $propertyA = Property::factory()->create();
    $propertyB = Property::factory()->create();
    $typeA = RoomType::factory()->for($propertyA)->create();
    $typeB = RoomType::factory()->for($propertyB)->create();
    Room::factory()->count(2)->for($propertyA)->create(['room_type_id' => $typeA->id]);
    $roomB = Room::factory()->for($propertyB)->create(['room_type_id' => $typeB->id]);

    RoomBlock::factory()->create([
        'property_id' => $propertyB->id,
        'room_id' => $roomB->id,
        'starts_on' => '2026-11-02',
        'ends_on' => '2026-11-03',
    ]);
    createOvernightStay($typeB, '2026-11-02', '2026-11-04');

    // Bind a custom HoldSource to prove Phase 16 holds integrate through the single OccupancySources seam.
    app()->bind(HoldSource::class, static fn (): HoldSource => new class($typeA->id) implements HoldSource
    {
        public function __construct(private int $roomTypeId) {}

        public function heldByNight(int $propertyId, array $roomTypeIds, CarbonImmutable $firstNight, CarbonImmutable $lastNight): array
        {
            return in_array($this->roomTypeId, $roomTypeIds, true)
                ? [$this->roomTypeId => ['2026-11-02' => 1]]
                : [];
        }
    });

    $service = app(AvailabilityService::class);
    $nightsA = $service->nights($typeA, Date::parse('2026-11-02'), Date::parse('2026-11-04'));

    expect($nightsA[0]->held)->toBe(1)
        ->and($nightsA[0]->available)->toBe(1)
        ->and($nightsA[1]->held)->toBe(0)
        ->and($nightsA[1]->available)->toBe(2);

    expect(fn () => $service->nightsForRoomTypes([$typeA, $typeB], Date::parse('2026-11-02'), Date::parse('2026-11-04')))
        ->toThrow(InvalidArgumentException::class);
});

test('batch availability query count stays constant as inventory grows', function (): void {
    $measure = function (int $roomTypeCount): int {
        $property = Property::factory()->create();
        $types = RoomType::factory()->count($roomTypeCount)->for($property)->create();

        foreach ($types as $type) {
            $room = Room::factory()->for($property)->create(['room_type_id' => $type->id]);
            RoomBlock::factory()->create([
                'property_id' => $property->id,
                'room_id' => $room->id,
                'starts_on' => '2026-11-03',
                'ends_on' => '2026-11-04',
            ]);
            createOvernightStay($type, '2026-11-02', '2026-11-04');
        }

        $dormType = RoomType::factory()->for($property)->bed()->create();
        $dorm = Room::factory()->for($property)->create(['room_type_id' => $dormType->id]);
        Bed::factory()->count(4)->create(['room_id' => $dorm->id]);
        $types->push($dormType);

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(AvailabilityService::class)->nightsForRoomTypes($types, Date::parse('2026-11-01'), Date::parse('2026-11-10'));
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    // Live booking holds add one grouped query regardless of inventory size.
    expect($measure(2))->toBe(5)->and($measure(6))->toBe(5);
});

test('ClaimInventory rechecks availability inside the lock and refuses stale reads', function (): void {
    $property = Property::factory()->create();
    $roomType = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->create(['room_type_id' => $roomType->id]);

    $arrival = CarbonImmutable::parse('2026-11-15');
    $departure = CarbonImmutable::parse('2026-11-17');

    // Earlier read saw 1 room available.
    expect(app(AvailabilityService::class)->availableForStay($roomType, $arrival, $departure))->toBe(1);

    // First claim succeeds and consumes the last room.
    $claimer = app(ClaimInventory::class);
    $unit = $claimer($roomType, $arrival, $departure, 1, static fn (RoomType $locked): ReservationUnit => createOvernightStay($locked, '2026-11-15', '2026-11-17'));
    expect($unit->exists)->toBeTrue();

    // Second claim fails inside the lock even though the caller previously saw 1 available.
    expect(fn () => $claimer($roomType, $arrival, $departure, 1, static fn (): bool => true))
        ->toThrow(ActionRefused::class);
});
