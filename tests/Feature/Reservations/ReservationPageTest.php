<?php

declare(strict_types=1);

use App\Actions\Meals\SeedMealPeriods;
use App\Enums\Rates\InclusionEnd;
use App\Enums\Rates\InclusionStart;
use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Meals;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationRemark;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\MealsTestHelper;
use Tests\Support\PropertyTestHelper;

test('reservation page returns multi-unit mixed-status details, occupants, remarks, sales person, and activity', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $salesPerson = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);

    $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe King']);
    $room1 = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id, 'number' => '101']);
    $room2 = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id, 'number' => '102']);
    $plan = RatePlan::factory()->for($property)->create(['name' => 'BAR']);
    $plan->roomTypes()->attach($roomType->id);
    RoomType::factory()->for($property)->archived()->create();
    RoomType::factory()->for(PropertyTestHelper::createProperty(live: true))->create();
    $source = BookingSource::factory()->for($property)->create(['name' => 'Phone']);

    $booker = Guest::factory()->for($property)->create(['full_name' => 'Booker Tan', 'nationality_code' => 'MY']);
    $guest1 = Guest::factory()->for($property)->create(['full_name' => 'Occupant One', 'nationality_code' => 'MY']);

    $reservation = Reservation::factory()->for($property)->create([
        'booker_guest_id' => $booker->id,
        'booking_source_id' => $source->id,
        'sales_person_id' => $salesPerson->id,
        'status' => ReservationStatus::InHouse,
    ]);

    ReservationRemark::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'kind' => RemarkKind::Dietary,
        'body' => 'No peanuts',
    ]);

    Feature::for($property)->activate(Meals::class);
    app(SeedMealPeriods::class)($property);
    MealsTestHelper::include($plan, MealsTestHelper::period($property, 'Breakfast'), InclusionStart::DayAfterArrival, InclusionEnd::DepartureDay);
    ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'arrival_date' => '2026-12-20',
        'departure_date' => '2026-12-24',
        'status' => UnitStatus::Confirmed,
    ]);

    // Unit 1: CheckedIn, 2 nights @ 200.50 = 401.00
    $unit1 = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'arrival_date' => '2026-12-20',
        'departure_date' => '2026-12-22',
        'status' => UnitStatus::CheckedIn,
        'checked_in_at' => now(),
    ]);
    UnitNight::factory()->create(['reservation_unit_id' => $unit1->id, 'date' => '2026-12-20', 'rate_plan_id' => $plan->id, 'room_id' => $room1->id, 'base_amount' => '200.50', 'amount' => '200.50']);
    UnitNight::factory()->create(['reservation_unit_id' => $unit1->id, 'date' => '2026-12-21', 'rate_plan_id' => $plan->id, 'room_id' => $room1->id, 'base_amount' => '200.50', 'amount' => '200.50']);
    UnitGuest::factory()->create(['reservation_unit_id' => $unit1->id, 'guest_id' => $guest1->id, 'is_primary' => true]);

    // Unit 2: Cancelled (should not add to staySummary room_nights or room_total)
    $unit2 = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'arrival_date' => '2026-12-20',
        'departure_date' => '2026-12-22',
        'status' => UnitStatus::Cancelled,
    ]);
    UnitNight::factory()->create(['reservation_unit_id' => $unit2->id, 'date' => '2026-12-20', 'rate_plan_id' => $plan->id, 'base_amount' => '200.50', 'amount' => '200.50']);

    $this->actingAs($frontDesk)->put(route('reservations.confirmation-letter.update', [
        'property' => $property, 'reservation' => $reservation,
    ]), ['locale' => 'ms', 'body' => 'Terima kasih', 'show_prices' => false])->assertSessionHasNoErrors();

    activity()
        ->performedOn($reservation)
        ->causedBy($frontDesk)
        ->event('reservation.created')
        ->withProperties(['property_id' => $property->id])
        ->tap(static function (Activity $activity) use ($property): void {
            $activity->property_id = $property->id;
        })
        ->log('Reservation created');

    $this->actingAs($frontDesk)
        ->get(route('reservations.show', ['property' => $property, 'reservation' => $reservation]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reservations/show')
            ->has('mealEntitlements', 2)
            ->where('mealEntitlements.0.mealPeriodName', 'Breakfast')
            ->where('id', $reservation->id)
            ->where('salesPerson.name', $salesPerson->name)
            ->has('editOptions.roomTypes', 1)
            ->where('editOptions.roomTypes.0.id', $roomType->id)
            ->where('editOptions.ratePlans.0.room_type_ids.0', $roomType->id)
            ->where('confirmationLetters.0.custom', false)
            ->where('confirmationLetters.1.body', 'Terima kasih')
            ->where('confirmationLetters.1.show_prices', false)
            ->where('remarks.dietary', 'No peanuts')
            ->where('money.room_total', '401.00')
            ->where('staySummary.unit_count', 1)
            ->where('staySummary.room_nights', 2)
            ->has('units', 2)
            ->where('units.0.unitTotal', '401.00')
            ->where('units.0.assignedLabel', '101')
            ->has('guests', 3) // non-staying booker + unit1 occupant + unit2 empty row
            ->has('activities', 2)
            ->where('activities.0.event', 'reservation.created')
            ->where('activities.1.event', 'reservation.confirmation_letter_updated'));
});

test('reservation page enforces permissions, redacts guest PII without guests.view, and isolates properties', function (): void {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $housekeeping = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Housekeeping);
    $frontDeskA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);

    $resViewOnlyRole = Role::query()->create(['property_id' => $propertyA->id, 'name' => 'Res View Only', 'guard_name' => 'web']);
    setPermissionsTeamId($propertyA->id);
    $resViewOnlyRole->givePermissionTo('reservations.view');
    $resViewOnly = PropertyTestHelper::addStaff($propertyA, $resViewOnlyRole);

    $booker = Guest::factory()->for($propertyA)->create(['full_name' => 'Secret Guest', 'email' => 'secret@example.com']);
    $sourceA = BookingSource::factory()->for($propertyA)->create();
    $resA = Reservation::factory()->for($propertyA)->create(['booker_guest_id' => $booker->id, 'booking_source_id' => $sourceA->id]);

    $bookerB = Guest::factory()->for($propertyB)->create();
    $sourceB = BookingSource::factory()->for($propertyB)->create();
    $resB = Reservation::factory()->for($propertyB)->create(['booker_guest_id' => $bookerB->id, 'booking_source_id' => $sourceB->id]);

    // No reservations.view -> 403
    $this->actingAs($housekeeping)
        ->get(route('reservations.show', ['property' => $propertyA, 'reservation' => $resA]))
        ->assertForbidden();

    // Foreign property reservation -> 404
    $this->actingAs($frontDeskA)
        ->get(route('reservations.show', ['property' => $propertyA, 'reservation' => $resB]))
        ->assertNotFound();

    // Malformed & oversized IDs -> 404, never 500
    $this->actingAs($frontDeskA)
        ->get('/p/'.$propertyA->code.'/reservations/abc')
        ->assertNotFound();
    $this->actingAs($frontDeskA)
        ->get('/p/'.$propertyA->code.'/reservations/99999999999999999999')
        ->assertNotFound();

    // reservations.view without guests.view -> redacts booker & guest PII
    $this->actingAs($resViewOnly)
        ->get(route('reservations.show', ['property' => $propertyA, 'reservation' => $resA]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('booker', null)
            ->where('editOptions', null)
            ->where('confirmationLetters', [])
            ->where('permissions.can_view_guests', false));
});

test('reservation page query count stays fixed as units and guests grow', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $roomType = RoomType::factory()->for($property)->create();
    $plan = RatePlan::factory()->for($property)->create();
    $source = BookingSource::factory()->for($property)->create();

    $buildRes = function (int $unitCount) use ($property, $roomType, $plan, $source): Reservation {
        $booker = Guest::factory()->for($property)->create();
        $res = Reservation::factory()->for($property)->create(['booker_guest_id' => $booker->id, 'booking_source_id' => $source->id]);

        for ($i = 0; $i < $unitCount; $i++) {
            $unit = ReservationUnit::factory()->create([
                'property_id' => $property->id,
                'reservation_id' => $res->id,
                'room_type_id' => $roomType->id,
                'rate_plan_id' => $plan->id,
                'arrival_date' => '2026-12-20',
                'departure_date' => '2026-12-22',
            ]);
            UnitNight::factory()->create(['reservation_unit_id' => $unit->id, 'date' => '2026-12-20', 'rate_plan_id' => $plan->id]);
            UnitNight::factory()->create(['reservation_unit_id' => $unit->id, 'date' => '2026-12-21', 'rate_plan_id' => $plan->id]);
            $g1 = Guest::factory()->for($property)->create();
            $g2 = Guest::factory()->for($property)->create();
            UnitGuest::factory()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $g1->id, 'is_primary' => true]);
            UnitGuest::factory()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $g2->id, 'is_primary' => false]);
        }

        return $res;
    };

    $small = $buildRes(1);
    $large = $buildRes(5);

    // Warm permission cache
    $this->actingAs($frontDesk)->get(route('reservations.show', ['property' => $property, 'reservation' => $small]))->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($frontDesk)->get(route('reservations.show', ['property' => $property, 'reservation' => $small]))->assertOk();
    $smallQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($frontDesk)->get(route('reservations.show', ['property' => $property, 'reservation' => $large]))->assertOk();
    $largeQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($largeQueries)->toBe($smallQueries);
});
