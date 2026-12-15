<?php

declare(strict_types=1);

use App\Actions\Portal\CancelPortalReservation;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\BookingSourceType;
use App\Events\FrontDesk\StayCancelled;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PortalTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    CityLedgerTestHelper::openBusinessDate($this->property, '2026-10-14');
    $this->company = CityLedgerTestHelper::company($this->property);
    $this->user = PortalTestHelper::companyUser($this->property, $this->company);

    $this->roomType = RoomType::factory()->for($this->property)->create(['name' => 'Deluxe', 'max_adults' => 2, 'max_children' => 1]);
    Room::factory()->for($this->property)->for($this->roomType)->create(['number' => '101']);
    Room::factory()->for($this->property)->for($this->roomType)->create(['number' => '102']);

    $this->plan = RatePlan::factory()->for($this->property)->create([
        'name' => 'Corporate',
        'pricing_basis' => PricingBasis::PerRoom,
        'company_access' => 'all',
        'company_in_portal' => true,
    ]);
    $this->plan->roomTypes()->attach($this->roomType->id);

    foreach (['2026-10-20', '2026-10-21'] as $date) {
        Rate::factory()->for($this->property)->for($this->plan)->for($this->roomType)->create(['date' => $date, 'amount' => '200.00']);
    }

    BookingSource::factory()->for($this->property)->create(['name' => 'Company', 'type' => BookingSourceType::Company, 'is_system' => true]);
});

test('the portal shows only plans given to the company and excludes public and day-use plans', function (): void {
    $public = RatePlan::factory()->for($this->property)->create(['name' => 'Public', 'company_access' => 'everyone']);
    $public->roomTypes()->attach($this->roomType->id);
    $dayUse = RatePlan::factory()->for($this->property)->create([
        'name' => 'Day',
        'pricing_basis' => PricingBasis::DayUse,
        'company_access' => 'all',
        'company_in_portal' => true,
        'day_use_min_hours' => 2,
        'day_use_max_hours' => 6,
    ]);
    $dayUse->roomTypes()->attach($this->roomType->id);

    $this->actingAs($this->user)
        ->get(route('portal.bookings.create', ['property' => $this->property]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('ratePlans', 1)
            ->where('ratePlans.0.id', $this->plan->id)
            ->where('ratePlans.0.room_types.0.id', $this->roomType->id)
            ->where('ratePlans.0.room_types.0.name', 'Deluxe'));
});

test('a company user books on credit and the server prices the stay again', function (): void {
    $response = $this->actingAs($this->user)->post(route('portal.bookings.store', ['property' => $this->property]), [
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
        'expected_total' => '400.00',
        'lines' => [[
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $this->plan->id,
            'adults' => 2,
            'guests' => [['full_name' => 'Tan Wei Ming']],
        ]],
    ]);

    $reservation = Reservation::query()->where('company_id', $this->company->id)->sole();

    $response->assertRedirect(route('portal.bookings.show', ['property' => $this->property, 'reservation' => $reservation->id]));
    expect($reservation->units)->toHaveCount(1);
});

test('portal searches reject arrays and match booking references regardless of case', function (): void {
    $url = route('portal.bookings.index', ['property' => $this->property]);
    $this->actingAs($this->user)->getJson($url.'?search[]=invalid')->assertUnprocessable();
    Reservation::factory()->for($this->property)->create(['company_id' => $this->company->id, 'external_reference' => 'GROUP-A']);

    $this->get($url.'?search=GROUP-A')->assertOk()->assertInertia(fn ($page) => $page->has('bookings', 1));
});

test('a stale portal request cannot cancel a reassigned stay', function (): void {
    $owner = CityLedgerTestHelper::owner($this->property);
    $source = BookingSource::query()->where('property_id', $this->property->id)->where('type', BookingSourceType::Company)->sole();
    $stay = CityLedgerTestHelper::book($owner, $this->company, $this->roomType->id, $this->plan->id, $source->id)->reservation;
    $other = CityLedgerTestHelper::company($this->property, ['name' => 'Other Co']);
    Reservation::query()->whereKey($stay->id)->update(['company_id' => $other->id]);
    $this->company->update(['portal_cancel_cutoff_days' => 1]);

    $action = app(CancelPortalReservation::class);
    foreach (['request', 'cancel'] as $method) {
        expect(fn () => $action->$method($this->user, $this->property, $this->company, $stay))
            ->toThrow(ModelNotFoundException::class);
    }
    expect($stay->refresh()->cancellation_requested_at)->toBeNull()
        ->and($stay->status->value)->toBe('confirmed');
});

test('a changed price is refused and writes nothing', function (): void {
    $this->actingAs($this->user)->post(route('portal.bookings.store', ['property' => $this->property]), [
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
        'expected_total' => '1.00',
        'lines' => [[
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $this->plan->id,
            'adults' => 2,
            'guests' => [['full_name' => 'Tan Wei Ming']],
        ]],
    ])->assertSessionHasErrors('booking');

    expect(Reservation::query()->count())->toBe(0);
});

test('a plan not given to the company is refused', function (): void {
    $hidden = RatePlan::factory()->for($this->property)->create([
        'name' => 'Hidden',
        'company_access' => 'all',
        'company_in_portal' => false,
    ]);
    $hidden->roomTypes()->attach($this->roomType->id);

    $this->actingAs($this->user)->post(route('portal.bookings.store', ['property' => $this->property]), [
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
        'expected_total' => '400.00',
        'lines' => [[
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $hidden->id,
            'adults' => 2,
            'guests' => [['full_name' => 'Tan Wei Ming']],
        ]],
    ])->assertSessionHasErrors('booking');

    expect(Reservation::query()->count())->toBe(0);
});

test('a suspended company cannot book and another company booking answers 404', function (): void {
    $this->company->update(['status' => CompanyStatus::Suspended]);

    $this->actingAs($this->user)->post(route('portal.bookings.store', ['property' => $this->property]), [
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
        'expected_total' => '400.00',
        'lines' => [[
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $this->plan->id,
            'adults' => 2,
            'guests' => [['full_name' => 'Tan Wei Ming']],
        ]],
    ])->assertSessionHasErrors('booking');

    $other = CityLedgerTestHelper::company($this->property, ['name' => 'Other Co']);
    $foreign = Reservation::factory()->for($this->property)->create(['company_id' => $other->id]);

    $this->actingAs($this->user)
        ->get(route('portal.bookings.show', ['property' => $this->property, 'reservation' => $foreign->id]))
        ->assertNotFound();
});

test('two rooms make two units with one guest each, and the quote matches', function (): void {
    $lines = [[
        'room_type_id' => $this->roomType->id,
        'rate_plan_id' => $this->plan->id,
        'adults' => 1,
    ], [
        'room_type_id' => $this->roomType->id,
        'rate_plan_id' => $this->plan->id,
        'adults' => 1,
    ]];
    $stay = ['arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22'];

    $this->actingAs($this->user)
        ->postJson(route('portal.bookings.quote', ['property' => $this->property]), [...$stay, 'lines' => $lines])
        ->assertOk()
        ->assertJsonPath('total', '800.00');

    $this->actingAs($this->user)->post(route('portal.bookings.store', ['property' => $this->property]), [
        ...$stay,
        'expected_total' => '800.00',
        'lines' => [
            [...$lines[0], 'guests' => [['full_name' => 'Aisha Rahman']]],
            [...$lines[1], 'guests' => [['full_name' => 'Ben Lim']]],
        ],
    ])->assertRedirect();

    $units = Reservation::query()->where('company_id', $this->company->id)->sole()->units()->with('guests.guest')->orderBy('id')->get();
    expect($units)->toHaveCount(2)
        ->and($units->map(fn ($unit): string => $unit->guests->sole()->guest->full_name)->all())->toBe(['Aisha Rahman', 'Ben Lim']);
});

test('a guest count that differs from the rooms is refused', function (): void {
    $this->actingAs($this->user)->post(route('portal.bookings.store', ['property' => $this->property]), [
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
        'expected_total' => '400.00',
        'lines' => [[
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $this->plan->id,
            'adults' => 2,
            'guests' => [['full_name' => 'One'], ['full_name' => 'Two']],
        ]],
    ])->assertSessionHasErrors('lines.0.guests');
});

test('a free cancel releases the rooms, a late one is requested and staff answer it', function (): void {
    $book = function (): Reservation {
        $this->actingAs($this->user)->post(route('portal.bookings.store', ['property' => $this->property]), [
            'arrival_date' => '2026-10-20',
            'departure_date' => '2026-10-22',
            'expected_total' => '400.00',
            'lines' => [[
                'room_type_id' => $this->roomType->id,
                'rate_plan_id' => $this->plan->id,
                'adults' => 1,
                'guests' => [['full_name' => 'Aisha Rahman']],
            ]],
        ])->assertSessionHasNoErrors();

        return Reservation::query()->where('company_id', $this->company->id)->latest('id')->firstOrFail();
    };
    $route = fn (string $name, Reservation $reservation): string => route($name, ['property' => $this->property, 'reservation' => $reservation]);

    $free = $book();
    $this->actingAs($this->user)->get($route('portal.bookings.confirmation', $free))->assertOk();
    $this->company->update(['portal_cancel_cutoff_days' => 1]);
    Event::fake([StayCancelled::class]);
    $this->actingAs($this->user)->post($route('portal.bookings.cancel', $free))->assertSessionHasNoErrors();
    expect($free->refresh()->status->value)->toBe('cancelled')
        ->and($free->units()->sole()->status->value)->toBe('cancelled');
    // The shared cancel Action ran, so inventory, door locks and the activity log follow.
    Event::assertDispatched(StayCancelled::class);

    $late = $book();
    $this->company->update(['portal_cancel_cutoff_days' => 30]);
    $this->actingAs($this->user)->post($route('portal.bookings.cancel', $late))->assertSessionHasErrors('booking');
    $this->actingAs($this->user)->post($route('portal.bookings.request-cancellation', $late))->assertSessionHasNoErrors();

    $owner = CityLedgerTestHelper::owner($this->property);
    $this->actingAs($owner)
        ->get(route('finance.city-ledger.cancellation-requests.index', ['property' => $this->property]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.reservation_id', $late->id));

    $other = PropertyTestHelper::createProperty(live: true);
    $this->actingAs(CityLedgerTestHelper::owner($other))
        ->post(route('finance.city-ledger.cancellation-requests.resolve', ['property' => $other, 'reservation' => $late]))
        ->assertNotFound();

    $this->actingAs($owner)
        ->post($route('finance.city-ledger.cancellation-requests.resolve', $late))
        ->assertRedirect();
    expect($late->refresh()->cancellation_resolved_at)->not->toBeNull();
});
