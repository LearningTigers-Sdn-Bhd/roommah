<?php

declare(strict_types=1);

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Guests\Guest;
use App\Models\Rates\Rate;
use App\Models\Rates\RateHourPrice;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Folio\FolioRouter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\Support\PropertyTestHelper;

function setupGroupBedDayUse(): array
{
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-20 08:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    BusinessDate::factory()->for($property)->create(['date' => '2026-12-20', 'status' => 'open']);

    $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe', 'sell_unit' => SellUnit::Room, 'max_adults' => 2, 'max_children' => 1]);
    $room1 = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id, 'number' => '101']);
    $room2 = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id, 'number' => '102']);

    $dormType = RoomType::factory()->for($property)->bed()->create(['name' => 'Dorm 4-Bed', 'max_adults' => 1, 'max_children' => 0]);
    $dormRoom = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $dormType->id, 'number' => 'D1']);
    $bed1 = Bed::factory()->for($dormRoom)->create(['label' => 'A']);
    $bed2 = Bed::factory()->for($dormRoom)->create(['label' => 'B']);
    $bed3 = Bed::factory()->for($dormRoom)->create(['label' => 'C']);

    $roomPlan = RatePlan::factory()->for($property)->create(['name' => 'Room BAR', 'pricing_basis' => PricingBasis::PerRoom]);
    $roomPlan->roomTypes()->attach($roomType->id);

    $bedPlan = RatePlan::factory()->for($property)->create(['name' => 'Bed Rate', 'pricing_basis' => PricingBasis::PerBed]);
    $bedPlan->roomTypes()->attach($dormType->id);

    $dayUsePlan = RatePlan::factory()->for($property)->create([
        'name' => 'Day Use',
        'pricing_basis' => PricingBasis::DayUse,
        'day_use_min_hours' => 2,
        'day_use_max_hours' => 8,
        'day_use_from' => '08:00:00',
        'day_use_until' => '22:00:00',
    ]);
    $dayUsePlan->roomTypes()->attach($roomType->id);

    foreach (['2026-12-20', '2026-12-21'] as $date) {
        Rate::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $roomPlan->id, 'room_type_id' => $roomType->id, 'date' => $date, 'amount' => '200.00']);
        Rate::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $bedPlan->id, 'room_type_id' => $dormType->id, 'date' => $date, 'amount' => '60.00']);
        $dayRate = Rate::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $dayUsePlan->id, 'room_type_id' => $roomType->id, 'date' => $date, 'amount' => '0.00']);
        RateHourPrice::factory()->create(['rate_id' => $dayRate->id, 'hours' => 4, 'amount' => '120.00']);
    }

    $source = BookingSource::factory()->for($property)->create(['type' => BookingSourceType::Direct, 'is_active' => true]);

    return compact('property', 'roomType', 'room1', 'room2', 'dormType', 'dormRoom', 'bed1', 'bed2', 'bed3', 'roomPlan', 'bedPlan', 'dayUsePlan', 'source');
}

test('mixed group booking preserves MasterPays, MasterPaysAll, and EachPays routing before and after group edits', function (): void {
    $s = setupGroupBedDayUse();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    $booker = Guest::factory()->for($s['property'])->create(['nationality_code' => 'MY']);

    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'billing_mode' => BillingMode::MasterPays->value,
            'group_name' => 'School Trip',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [
                ['room_type_id' => $s['roomType']->id, 'rate_plan_id' => $s['roomPlan']->id, 'adults' => 2, 'room_id' => $s['room1']->id],
                ['room_type_id' => $s['dormType']->id, 'rate_plan_id' => $s['bedPlan']->id, 'adults' => 1, 'beds' => 2, 'bed_ids' => [$s['bed1']->id, $s['bed2']->id]],
            ],
        ])
        ->assertSessionHasNoErrors();

    $reservation = Reservation::query()->where('property_id', $s['property']->id)->firstOrFail();
    $units = $reservation->units()->orderBy('id')->get();
    expect($units)->toHaveCount(3);

    $router = app(FolioRouter::class);
    $roomCode = TransactionCode::query()->where('property_id', $s['property']->id)->where('system_key', SystemTransactionCode::RoomRevenue->value)->firstOrFail();
    $fnbCode = TransactionCode::query()->where('property_id', $s['property']->id)->where('system_key', SystemTransactionCode::FoodAndBeverageRevenue->value)->firstOrFail();

    // MasterPays: Room routes to Master folio, F&B stays on Unit (null until unit folio exists)
    expect($router->targetFor($units[0], $roomCode))->not->toBeNull()
        ->and($router->targetFor($units[0], $fnbCode))->toBeNull();

    // Switch to MasterPaysAll: BOTH Room and F&B route to Master folio
    $this->actingAs($manager)
        ->put(route('reservations.group.update', ['property' => $s['property'], 'reservation' => $reservation]), [
            'group_name' => 'School Trip Updated',
            'billing_mode' => BillingMode::MasterPaysAll->value,
        ])
        ->assertSessionHasNoErrors();

    expect($reservation->refresh()->group_name)->toBe('School Trip Updated')
        ->and($router->targetFor($units[0], $roomCode))->not->toBeNull()
        ->and($router->targetFor($units[0], $fnbCode))->not->toBeNull();

    // Switch to EachPays: neither routes to Master folio
    $this->actingAs($manager)
        ->put(route('reservations.group.update', ['property' => $s['property'], 'reservation' => $reservation]), [
            'group_name' => 'School Trip Updated',
            'billing_mode' => BillingMode::EachPays->value,
        ])
        ->assertSessionHasNoErrors();

    expect($router->targetFor($units[0], $roomCode))->toBeNull()
        ->and($router->targetFor($units[0], $fnbCode))->toBeNull();
});

test('whole-dorm booking consumes all active beds and conflicts with individual bed bookings', function (): void {
    $s = setupGroupBedDayUse();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    $booker = Guest::factory()->for($s['property'])->create(['nationality_code' => 'MY']);

    // Book whole dorm (3 active beds)
    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $s['dormType']->id,
                'rate_plan_id' => $s['bedPlan']->id,
                'adults' => 1,
                'whole_room_id' => $s['dormRoom']->id,
            ]],
        ])
        ->assertSessionHasNoErrors();

    $reservation = Reservation::query()->where('property_id', $s['property']->id)->firstOrFail();
    expect($reservation->units()->count())->toBe(3)
        ->and($reservation->units()->where('whole_room_id', $s['dormRoom']->id)->count())->toBe(3);

    // Individual bed booking on the same dates is refused (all 3 beds consumed!)
    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $s['dormType']->id,
                'rate_plan_id' => $s['bedPlan']->id,
                'adults' => 1,
                'beds' => 1,
                'bed_ids' => [$s['bed1']->id],
            ]],
        ])
        ->assertSessionHasErrors();
});

test('day-use allows valid adjacent time slots and refuses overlapping day-use or overnight stays', function (): void {
    $s = setupGroupBedDayUse();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    $booker = Guest::factory()->for($s['property'])->create(['nationality_code' => 'MY']);

    // Slot 1: 10:00 - 14:00 on Room 101 -> succeeds
    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'stay_type' => StayType::DayUse->value,
            'arrival_date' => '2026-12-20',
            'start_time' => '10:00',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $s['roomType']->id,
                'rate_plan_id' => $s['dayUsePlan']->id,
                'adults' => 2,
                'hours' => 4,
                'room_id' => $s['room1']->id,
            ]],
        ])
        ->assertSessionHasNoErrors();

    // Adjacent Slot 2: 14:00 - 18:00 on Room 101 -> succeeds!
    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'stay_type' => StayType::DayUse->value,
            'arrival_date' => '2026-12-20',
            'start_time' => '14:00',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $s['roomType']->id,
                'rate_plan_id' => $s['dayUsePlan']->id,
                'adults' => 2,
                'hours' => 4,
                'room_id' => $s['room1']->id,
            ]],
        ])
        ->assertSessionHasNoErrors();

    // Overlapping Slot 3: 12:00 - 16:00 on Room 101 -> refused!
    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'stay_type' => StayType::DayUse->value,
            'arrival_date' => '2026-12-20',
            'start_time' => '12:00',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $s['roomType']->id,
                'rate_plan_id' => $s['dayUsePlan']->id,
                'adults' => 2,
                'hours' => 4,
                'room_id' => $s['room1']->id,
            ]],
        ])
        ->assertSessionHasErrors();

    // Overnight stay on Room 102 blocks overlapping day-use on Room 102
    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $s['roomType']->id,
                'rate_plan_id' => $s['roomPlan']->id,
                'adults' => 2,
                'room_id' => $s['room2']->id,
            ]],
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'stay_type' => StayType::DayUse->value,
            'arrival_date' => '2026-12-20',
            'start_time' => '14:00',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $s['roomType']->id,
                'rate_plan_id' => $s['dayUsePlan']->id,
                'adults' => 2,
                'hours' => 4,
                'room_id' => $s['room2']->id,
            ]],
        ])
        ->assertSessionHasErrors();
});

test('group add-on and group price writes are all-or-nothing when one unit is terminal', function (): void {
    $s = setupGroupBedDayUse();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    $booker = Guest::factory()->for($s['property'])->create(['nationality_code' => 'MY']);

    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $s['property']]), [
            'booking_source_id' => $s['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
            'lines' => [
                ['room_type_id' => $s['roomType']->id, 'rate_plan_id' => $s['roomPlan']->id, 'adults' => 2, 'room_id' => $s['room1']->id],
                ['room_type_id' => $s['roomType']->id, 'rate_plan_id' => $s['roomPlan']->id, 'adults' => 2, 'room_id' => $s['room2']->id],
            ],
        ])
        ->assertSessionHasNoErrors();

    $reservation = Reservation::query()->where('property_id', $s['property']->id)->firstOrFail();
    $units = $reservation->units()->orderBy('id')->get();
    $units[1]->forceFill(['status' => UnitStatus::CheckedOut, 'checked_in_at' => now(), 'checked_out_at' => now()])->save();

    $chargeItem = ChargeItem::query()->where('property_id', $s['property']->id)->active()->firstOrFail();
    $chargeItem->update(['default_amount' => '30.00']);

    $selection = ['unit_ids' => [$units[0]->id, $units[1]->id + 1000]];
    $this->actingAs($manager)
        ->post(route('reservations.group.add-ons.store', ['property' => $s['property'], 'reservation' => $reservation]), $selection + [
            'charge_item_id' => $chargeItem->id,
        ])->assertNotFound();
    $this->put(route('reservations.group.price.update', ['property' => $s['property'], 'reservation' => $reservation]), $selection + [
        'price' => '150.00',
        'reason' => 'Group rate',
    ])->assertNotFound();
    expect($units[0]->addOns()->count())->toBe(0)
        ->and($units[0]->nights()->firstOrFail()->amount)->toBe('200.00');

    // Group add-on fails on unit 2 -> rolls back unit 1 too!
    $this->actingAs($manager)
        ->post(route('reservations.group.add-ons.store', ['property' => $s['property'], 'reservation' => $reservation]), [
            'unit_ids' => [$units[0]->id, $units[1]->id],
            'charge_item_id' => $chargeItem->id,
        ])
        ->assertSessionHasErrors('form');

    expect($units[0]->addOns()->count())->toBe(0);

    // Group price change fails on unit 2 -> rolls back unit 1 too!
    $this->actingAs($manager)
        ->put(route('reservations.group.price.update', ['property' => $s['property'], 'reservation' => $reservation]), [
            'unit_ids' => [$units[0]->id, $units[1]->id],
            'price' => '150.00',
            'reason' => 'Group rate',
        ])
        ->assertSessionHasErrors('form');

    expect($units[0]->nights()->firstOrFail()->amount)->toBe('200.00');
});

test('entered day-use prices require the same permission and reason as overrides', function (): void {
    $s = setupGroupBedDayUse();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    $frontDesk = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::FrontDesk);
    $booker = Guest::factory()->for($s['property'])->create(['nationality_code' => 'MY']);
    $payload = [
        'booking_source_id' => $s['source']->id,
        'stay_type' => StayType::DayUse->value,
        'arrival_date' => '2026-12-20',
        'start_time' => '10:00',
        'guests' => [['guest_id' => $booker->id, 'stays_in' => 0]],
        'lines' => [[
            'room_type_id' => $s['roomType']->id,
            'rate_plan_id' => $s['roomPlan']->id,
            'adults' => 2,
            'hours' => 4,
            'room_id' => $s['room1']->id,
            'override_total' => '80.00',
        ]],
    ];
    $store = route('reservations.store', ['property' => $s['property']]);

    $this->actingAs($frontDesk)->post($store, $payload)->assertSessionHasErrors();
    $this->actingAs($manager)->post($store, $payload)->assertSessionHasErrors();
    expect(Reservation::query()->where('property_id', $s['property']->id)->count())->toBe(0);

    $payload['lines'][0]['override_reason'] = 'Agreed day-use rate';
    $this->post($store, $payload)->assertSessionHasNoErrors();
    $reservation = Reservation::query()->where('property_id', $s['property']->id)->firstOrFail();
    expect($reservation->units()->firstOrFail()->dayUse()->firstOrFail()->amount)->toBe('80.00');
});
