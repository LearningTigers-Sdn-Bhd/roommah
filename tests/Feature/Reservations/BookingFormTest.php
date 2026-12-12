<?php

declare(strict_types=1);

use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Guests\Guest;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\Support\PropertyTestHelper;

function seedBookingSetup(string $businessDate = '2026-12-20'): array
{
    Carbon::setTestNow(CarbonImmutable::parse($businessDate.' 10:00:00', 'UTC'));

    $property = PropertyTestHelper::createProperty(live: true);
    BusinessDate::factory()->for($property)->create([
        'date' => $businessDate,
        'status' => 'open',
    ]);

    $roomTypeA = RoomType::factory()->for($property)->create([
        'name' => 'Deluxe King',
        'max_adults' => 2,
        'max_children' => 1,
    ]);
    $roomA1 = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomTypeA->id, 'number' => '101']);
    $roomA2 = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomTypeA->id, 'number' => '102']);

    $roomTypeB = RoomType::factory()->for($property)->create([
        'name' => 'Suite',
        'max_adults' => 3,
        'max_children' => 2,
    ]);
    $roomB1 = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomTypeB->id, 'number' => '201']);

    $plan = RatePlan::factory()->for($property)->create([
        'name' => 'Best Available Rate',
        'pricing_basis' => PricingBasis::PerRoom,
    ]);
    $plan->roomTypes()->attach([$roomTypeA->id, $roomTypeB->id]);

    foreach (['2026-12-20', '2026-12-21', '2026-12-22'] as $date) {
        Rate::factory()->create([
            'property_id' => $property->id,
            'rate_plan_id' => $plan->id,
            'room_type_id' => $roomTypeA->id,
            'date' => $date,
            'amount' => '200.00',
        ]);
        Rate::factory()->create([
            'property_id' => $property->id,
            'rate_plan_id' => $plan->id,
            'room_type_id' => $roomTypeB->id,
            'date' => $date,
            'amount' => '350.00',
        ]);
    }

    $source = BookingSource::factory()->for($property)->create([
        'name' => 'Phone',
        'type' => BookingSourceType::Direct,
        'is_active' => true,
    ]);

    return compact('property', 'roomTypeA', 'roomA1', 'roomA2', 'roomTypeB', 'roomB1', 'plan', 'source');
}

test('booking form routes enforce permissions and property scoping', function (): void {
    $setup = seedBookingSetup();
    $property = $setup['property'];
    $otherProperty = PropertyTestHelper::createProperty(live: true);

    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($housekeeping)
        ->get(route('reservations.new', ['property' => $property]))
        ->assertForbidden();

    $this->actingAs($housekeeping)
        ->post(route('reservations.store', ['property' => $property]), [])
        ->assertForbidden();

    $this->actingAs($frontDesk)
        ->get(route('reservations.new', ['property' => $otherProperty]))
        ->assertNotFound();

    $this->actingAs($frontDesk)
        ->get(route('reservations.new', ['property' => $property]))
        ->assertOk();
});

test('quote and free-units return server prices and available rooms', function (): void {
    $setup = seedBookingSetup();
    $property = $setup['property'];
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)
        ->postJson(route('reservations.quote', ['property' => $property]), [
            'room_type_id' => $setup['roomTypeA']->id,
            'rate_plan_id' => $setup['plan']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'adults' => 2,
        ])
        ->assertOk()
        ->assertJsonPath('unitTotal', '400.00')
        ->assertJsonPath('lineTotal', '400.00')
        ->assertJsonPath('available', 2)
        ->assertJsonCount(2, 'nights');

    $this->actingAs($frontDesk)
        ->getJson(route('reservations.free-units', [
            'property' => $property,
            'room_type_id' => $setup['roomTypeA']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
        ]))
        ->assertOk()
        ->assertJsonCount(2, 'units');
});

test('multi-unit booking creates guests, preserves picks, syncs master routing, and uses server prices', function (): void {
    $setup = seedBookingSetup();
    $property = $setup['property'];
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $existingGuest = Guest::factory()->for($property)->create(['nationality_code' => 'MY']);
    $addOnItem = ChargeItem::query()->where('property_id', $property->id)->active()->firstOrFail();
    $addOnItem->update(['default_amount' => '25.00']);

    $response = $this->actingAs($frontDesk)
        ->post(route('reservations.store', ['property' => $property]), [
            'booking_source_id' => $setup['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'billing_mode' => BillingMode::MasterPays->value,
            'group_name' => 'Tan Family',
            'guests' => [
                [
                    'full_name' => 'Tan Wei Ming',
                    'nationality_code' => 'MY',
                    'stays_in' => 0,
                ],
                [
                    'guest_id' => $existingGuest->id,
                    'stays_in' => 1,
                ],
            ],
            'lines' => [
                [
                    'room_type_id' => $setup['roomTypeA']->id,
                    'rate_plan_id' => $setup['plan']->id,
                    'adults' => 2,
                    'room_id' => $setup['roomA2']->id,
                    'add_ons' => [
                        ['charge_item_id' => $addOnItem->id, 'quantity' => 1],
                    ],
                ],
                [
                    'room_type_id' => $setup['roomTypeB']->id,
                    'rate_plan_id' => $setup['plan']->id,
                    'adults' => 2,
                    'room_id' => $setup['roomB1']->id,
                ],
            ],
        ]);

    $reservation = Reservation::query()->where('property_id', $property->id)->first();

    expect($reservation)->not->toBeNull();
    $response->assertRedirect('/p/'.$property->code.'/reservations/'.$reservation->id);

    $units = $reservation->units()->with(['nights', 'guests', 'addOns'])->orderBy('id')->get();
    expect($units)->toHaveCount(2)
        ->and($units[0]->nights->pluck('room_id')->unique()->all())->toBe([$setup['roomA2']->id])
        ->and($units[0]->nights->pluck('amount')->all())->toBe(['200.00', '200.00'])
        ->and($units[1]->nights->pluck('room_id')->unique()->all())->toBe([$setup['roomB1']->id])
        ->and($units[1]->nights->pluck('amount')->all())->toBe(['350.00', '350.00'])
        ->and($reservation->folios()->count())->toBe(1)
        ->and($reservation->routingRules()->count())->toBe(1);
});

test('price override requires reservations.change-price and a reason, separate from restriction override', function (): void {
    $setup = seedBookingSetup();
    $property = $setup['property'];
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $guest = Guest::factory()->for($property)->create(['nationality_code' => 'MY']);

    Rate::query()
        ->where('rate_plan_id', $setup['plan']->id)
        ->where('room_type_id', $setup['roomTypeA']->id)
        ->whereDate('date', '2026-12-20')
        ->update(['stop_sell' => true]);

    $payload = [
        'booking_source_id' => $setup['source']->id,
        'arrival_date' => '2026-12-20',
        'departure_date' => '2026-12-22',
        'guests' => [['guest_id' => $guest->id, 'stays_in' => 0]],
        'lines' => [[
            'room_type_id' => $setup['roomTypeA']->id,
            'rate_plan_id' => $setup['plan']->id,
            'adults' => 2,
            'override_total' => '300.00',
            'override_reason' => 'VIP discount',
            'restriction_override_reason' => 'Manager approved',
        ]],
    ];

    // Front desk cannot override restrictions
    $this->actingAs($frontDesk)
        ->post(route('reservations.store', ['property' => $property]), $payload)
        ->assertSessionHasErrors('lines.0.restriction_override_reason');

    // Manager without price override reason is refused
    $noPriceReason = $payload;
    $noPriceReason['lines'][0]['override_reason'] = '';
    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $property]), $noPriceReason)
        ->assertSessionHasErrors('lines.0.override_reason');

    // Front desk cannot override price even when no restriction exists
    Rate::query()
        ->where('rate_plan_id', $setup['plan']->id)
        ->where('room_type_id', $setup['roomTypeA']->id)
        ->update(['stop_sell' => false]);
    $this->actingAs($frontDesk)
        ->post(route('reservations.store', ['property' => $property]), $payload)
        ->assertSessionHasErrors('lines.0.override_total');

    // Manager with both permissions and reasons succeeds
    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $property]), $payload)
        ->assertSessionHasNoErrors();

    $reservation = Reservation::query()->where('property_id', $property->id)->firstOrFail();
    expect($reservation->units()->firstOrFail()->nights()->orderBy('date')->pluck('amount')->all())
        ->toBe(['150.00', '150.00']);
});

test('stale room pick or sold-out second line rolls back entire booking including newly created guests', function (): void {
    $setup = seedBookingSetup();
    $property = $setup['property'];
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $existingGuest = Guest::factory()->for($property)->create(['nationality_code' => 'MY']);

    // Book room B1 first so Suite (1 room total) is sold out and room A1 is taken
    $this->actingAs($frontDesk)
        ->post(route('reservations.store', ['property' => $property]), [
            'booking_source_id' => $setup['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'guests' => [['guest_id' => $existingGuest->id, 'stays_in' => 0]],
            'lines' => [
                [
                    'room_type_id' => $setup['roomTypeA']->id,
                    'rate_plan_id' => $setup['plan']->id,
                    'adults' => 2,
                    'room_id' => $setup['roomA1']->id,
                ],
                [
                    'room_type_id' => $setup['roomTypeB']->id,
                    'rate_plan_id' => $setup['plan']->id,
                    'adults' => 2,
                    'room_id' => $setup['roomB1']->id,
                ],
            ],
        ])
        ->assertSessionHasNoErrors();

    $guestCountBefore = Guest::query()->where('property_id', $property->id)->count();
    $reservationCountBefore = Reservation::query()->where('property_id', $property->id)->count();

    // Attempt stale pick on room A1 with a brand-new guest -> rolls back guest too
    $this->actingAs($frontDesk)
        ->post(route('reservations.store', ['property' => $property]), [
            'booking_source_id' => $setup['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'guests' => [['full_name' => 'Should Roll Back', 'nationality_code' => 'MY', 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $setup['roomTypeA']->id,
                'rate_plan_id' => $setup['plan']->id,
                'adults' => 2,
                'room_id' => $setup['roomA1']->id,
            ]],
        ])
        ->assertSessionHasErrors('lines.0.room_id');

    expect(Guest::query()->where('property_id', $property->id)->count())->toBe($guestCountBefore)
        ->and(Reservation::query()->where('property_id', $property->id)->count())->toBe($reservationCountBefore);

    // Attempt multi-unit booking where line 1 is free (room A2) but line 2 (Suite) is sold out -> rolls back all
    $this->actingAs($frontDesk)
        ->post(route('reservations.store', ['property' => $property]), [
            'booking_source_id' => $setup['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'guests' => [['full_name' => 'Sold Out Rollback', 'nationality_code' => 'MY', 'stays_in' => 0]],
            'lines' => [
                [
                    'room_type_id' => $setup['roomTypeA']->id,
                    'rate_plan_id' => $setup['plan']->id,
                    'adults' => 2,
                    'room_id' => $setup['roomA2']->id,
                ],
                [
                    'room_type_id' => $setup['roomTypeB']->id,
                    'rate_plan_id' => $setup['plan']->id,
                    'adults' => 2,
                ],
            ],
        ])
        ->assertSessionHasErrors();

    expect(Guest::query()->where('property_id', $property->id)->count())->toBe($guestCountBefore)
        ->and(Reservation::query()->where('property_id', $property->id)->count())->toBe($reservationCountBefore);
});

test('stale quote is recalculated on save inside the transaction', function (): void {
    $setup = seedBookingSetup();
    $property = $setup['property'];
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $guest = Guest::factory()->for($property)->create(['nationality_code' => 'MY']);

    // Initial quote sees 200.00/night (400.00 total)
    $this->actingAs($frontDesk)
        ->postJson(route('reservations.quote', ['property' => $property]), [
            'room_type_id' => $setup['roomTypeA']->id,
            'rate_plan_id' => $setup['plan']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'adults' => 2,
        ])
        ->assertOk()
        ->assertJsonPath('unitTotal', '400.00');

    // Rate changes before booking is submitted
    Rate::query()
        ->where('rate_plan_id', $setup['plan']->id)
        ->where('room_type_id', $setup['roomTypeA']->id)
        ->update(['amount' => '260.00']);

    $this->actingAs($frontDesk)
        ->post(route('reservations.store', ['property' => $property]), [
            'booking_source_id' => $setup['source']->id,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'guests' => [['guest_id' => $guest->id, 'stays_in' => 0]],
            'lines' => [[
                'room_type_id' => $setup['roomTypeA']->id,
                'rate_plan_id' => $setup['plan']->id,
                'adults' => 2,
            ]],
        ])
        ->assertSessionHasNoErrors();

    $reservation = Reservation::query()->where('property_id', $property->id)->firstOrFail();
    expect($reservation->units()->firstOrFail()->nights()->orderBy('date')->pluck('amount')->all())
        ->toBe(['260.00', '260.00']);
});

test('malformed ids, wrong field types, and invalid amounts return validation errors, never 500', function (): void {
    $setup = seedBookingSetup();
    $property = $setup['property'];
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)
        ->postJson(route('reservations.store', ['property' => $property]), [
            'booking_source_id' => 'abc',
            'arrival_date' => ['2026-12-20'],
            'departure_date' => 'not-a-date',
            'guests' => [['guest_id' => '99999999999999999999', 'full_name' => ['array']]],
            'lines' => [[
                'room_type_id' => 'abc',
                'rate_plan_id' => '99999999999999999999',
                'adults' => -1,
                'override_total' => '1e99999999',
            ]],
        ])
        ->assertUnprocessable();

    $this->actingAs($frontDesk)
        ->postJson(route('reservations.quote', ['property' => $property]), [
            'room_type_id' => 'abc',
            'rate_plan_id' => '99999999999999999999',
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
            'adults' => 2,
            'override_total' => '-50.00',
        ])
        ->assertUnprocessable();
});

test('failed booking validation keeps nested identity numbers out of flashed input', function (): void {
    $property = seedBookingSetup()['property'];
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);

    $this->actingAs($manager)
        ->post(route('reservations.store', ['property' => $property]), [
            'arrival_date' => '2026-12-20',
            'guests' => [['full_name' => 'Sample Guest', 'identity_type' => 'mykad', 'identity_number' => '123456789012']],
        ])
        ->assertSessionHasErrors('booking_source_id')
        ->assertSessionMissing('_old_input.guests')
        ->assertSessionHas('_old_input.arrival_date', '2026-12-20');

    $this->postJson(route('reservations.store', ['property' => $property]), [
        'guests' => [['identity_type' => 'mykad', 'identity_number' => ['invalid']]],
    ])->assertUnprocessable()->assertJsonValidationErrors('guests.0.identity_number');
});
