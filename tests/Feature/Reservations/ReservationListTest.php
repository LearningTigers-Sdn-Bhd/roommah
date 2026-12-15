<?php

declare(strict_types=1);

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\ReservationViewRule;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationRemark;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationView;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PropertyTestHelper;

function createListedReservation(
    Property $property,
    RoomType $roomType,
    RatePlan $plan,
    BookingSource $source,
    string $arrival,
    string $departure,
    UnitStatus $unitStatus = UnitStatus::Confirmed,
    ?Guest $booker = null,
    string $nightlyAmount = '150.00',
): Reservation {
    $booker ??= Guest::factory()->for($property)->create(['nationality_code' => 'MY']);
    $reservation = Reservation::factory()->for($property)->create([
        'booker_guest_id' => $booker->id,
        'booking_source_id' => $source->id,
        'status' => ReservationStatus::fromUnits([$unitStatus]),
    ]);
    $unit = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'status' => $unitStatus,
        'checked_in_at' => in_array($unitStatus, [UnitStatus::CheckedIn, UnitStatus::CheckedOut], true) ? now() : null,
        'checked_out_at' => $unitStatus === UnitStatus::CheckedOut ? now() : null,
    ]);

    for ($d = CarbonImmutable::parse($arrival); $d->lt(CarbonImmutable::parse($departure)); $d = $d->addDay()) {
        UnitNight::factory()->create([
            'reservation_unit_id' => $unit->id,
            'date' => $d->toDateString(),
            'rate_plan_id' => $plan->id,
            'base_amount' => $nightlyAmount,
            'amount' => $nightlyAmount,
        ]);
    }

    return $reservation;
}

test('reservation list and export enforce permissions and property isolation', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-25 10:00:00', 'UTC'));
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    BusinessDate::factory()->for($propertyA)->create(['date' => '2026-12-20', 'status' => 'open']);
    BusinessDate::factory()->for($propertyB)->create(['date' => '2026-12-20', 'status' => 'open']);

    $housekeeping = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Housekeeping);
    $frontDesk = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);

    $this->actingAs($housekeeping)
        ->get(route('reservations.index', ['property' => $propertyA]))
        ->assertForbidden();

    $this->actingAs($housekeeping)
        ->get(route('reservations.export', ['property' => $propertyA, 'filter' => ['tab' => 'arrivals']]))
        ->assertForbidden();

    $this->actingAs($frontDesk)
        ->get(route('reservations.index', ['property' => $propertyB]))
        ->assertNotFound();

    $srcA = BookingSource::factory()->for($propertyA)->create(['is_active' => false]);

    // Foreign property reservation never leaks into propertyA list
    $rtB = RoomType::factory()->for($propertyB)->create();
    $rpB = RatePlan::factory()->for($propertyB)->create();
    $srcB = BookingSource::factory()->for($propertyB)->create();
    createListedReservation($propertyB, $rtB, $rpB, $srcB, '2026-12-20', '2026-12-22');

    $this->actingAs($frontDesk)
        ->get(route('reservations.index', ['property' => $propertyA]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reservations/index')
            ->where('businessDate', '2026-12-20')
            ->where('bookingSources', fn ($sources) => $sources->contains('id', $srcA->id) && ! $sources->contains('id', $srcB->id))
            ->where('statuses', fn ($statuses) => $statuses->contains('value', ReservationStatus::InHouse->value))
            ->has('items', 0));
});

test('relative views use business date, ledger distinguishes paid vs billed, and sort falls back safely', function (): void {
    // Wall clock is Dec 25, but open business date is Dec 20
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-25 10:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    BusinessDate::factory()->for($property)->create(['date' => '2026-12-20', 'status' => 'open']);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $roomType = RoomType::factory()->for($property)->create();
    $plan = RatePlan::factory()->for($property)->create();
    $source = BookingSource::factory()->for($property)->create();

    $arriving = createListedReservation($property, $roomType, $plan, $source, '2026-12-20', '2026-12-22', UnitStatus::Confirmed);
    $departing = createListedReservation($property, $roomType, $plan, $source, '2026-12-18', '2026-12-20', UnitStatus::CheckedIn);
    $inHouse = createListedReservation($property, $roomType, $plan, $source, '2026-12-19', '2026-12-22', UnitStatus::CheckedIn);
    ReservationRemark::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $inHouse->id,
        'kind' => RemarkKind::Dietary,
        'body' => 'Halal only',
    ]);

    // Post charge 300.00, cash payment -100.00, direct bill -50.00 -> charged 300, paid 100, billed 50, balance 150
    $folio = Folio::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $arriving->id,
        'reservation_unit_id' => $arriving->units()->firstOrFail()->id,
        'type' => FolioType::Unit,
        'status' => FolioStatus::Open,
    ]);
    $roomCode = TransactionCode::query()->where('property_id', $property->id)->where('system_key', SystemTransactionCode::RoomRevenue->value)->firstOrFail();
    $cashCode = TransactionCode::query()->where('property_id', $property->id)->where('system_key', SystemTransactionCode::CashPayment->value)->firstOrFail();
    $directBillCode = TransactionCode::query()->where('property_id', $property->id)->where('system_key', SystemTransactionCode::DirectBillPayment->value)->firstOrFail();

    FolioLine::factory()->create([
        'property_id' => $property->id,
        'folio_id' => $folio->id,
        'transaction_code_id' => $roomCode->id,
        'kind' => TransactionKind::Charge,
        'amount' => '300.00',
        'posting_date' => '2026-12-20',
        'posting_group' => (string) Str::uuid(),
    ]);
    FolioLine::factory()->create([
        'property_id' => $property->id,
        'folio_id' => $folio->id,
        'transaction_code_id' => $cashCode->id,
        'kind' => TransactionKind::Payment,
        'amount' => '-100.00',
        'posting_date' => '2026-12-20',
        'posting_group' => (string) Str::uuid(),
    ]);
    FolioLine::factory()->create([
        'property_id' => $property->id,
        'folio_id' => $folio->id,
        'transaction_code_id' => $directBillCode->id,
        'kind' => TransactionKind::Payment,
        'amount' => '-50.00',
        'posting_date' => '2026-12-20',
        'posting_group' => (string) Str::uuid(),
    ]);

    // Arrivals tab shows only arriving on business date (2026-12-20), with exact ledger breakdown & unknown sort fallback
    $this->actingAs($frontDesk)
        ->get(route('reservations.index', ['property' => $property, 'filter' => ['tab' => 'arrivals'], 'sort' => 'invalid_column']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.sort', 'arrival')
            ->has('items', 1)
            ->where('items.0.id', $arriving->id)
            ->where('items.0.roomTotal', '300.00')
            ->where('items.0.charged', '300.00')
            ->where('items.0.paid', '100.00')
            ->where('items.0.billed', '50.00')
            ->where('items.0.balance', '150.00'));

    // Departures tab shows only departing on business date
    $this->actingAs($frontDesk)
        ->get(route('reservations.index', ['property' => $property, 'filter' => ['tab' => 'departures']]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items', 1)
            ->where('items.0.id', $departing->id));

    // Diet tab shows only reservation with dietary remark
    $this->actingAs($frontDesk)
        ->get(route('reservations.index', ['property' => $property, 'filter' => ['tab' => 'diet']]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items', 1)
            ->where('items.0.id', $inHouse->id));
});

test('export shares filter parity, refuses all-dates or >366 days, and neutralizes spreadsheet formulas', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    BusinessDate::factory()->for($property)->create(['date' => '2026-12-20', 'status' => 'open']);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $roomType = RoomType::factory()->for($property)->create();
    $plan = RatePlan::factory()->for($property)->create();
    $source = BookingSource::factory()->for($property)->create();

    $formulaGuest = Guest::factory()->for($property)->create([
        'full_name' => '=HYPERLINK("https://evil.example","Click")',
        'nationality_code' => 'MY',
    ]);
    $res = createListedReservation($property, $roomType, $plan, $source, '2026-12-20', '2026-12-22', UnitStatus::Confirmed, $formulaGuest);

    // All dates refused
    $this->actingAs($frontDesk)
        ->get(route('reservations.export', ['property' => $property, 'filter' => ['stay' => 'all']]))
        ->assertUnprocessable();

    // >366 days refused
    $this->actingAs($frontDesk)
        ->get(route('reservations.export', ['property' => $property, 'filter' => ['stay' => '2026-01-01_2027-06-01']]))
        ->assertUnprocessable();

    foreach (['reservations.export', 'reservations.export.pdf'] as $route) {
        $this->getJson(route($route, ['property' => $property, 'filter' => ['stay' => '2026-01-01_']]))
            ->assertUnprocessable()->assertJsonPath('code', 'export_all_dates_refused');
    }

    // Valid range exports exact matching row with formula neutralized
    $response = $this->actingAs($frontDesk)
        ->get(route('reservations.export', ['property' => $property, 'filter' => ['tab' => 'arrivals']]))
        ->assertOk();

    $csv = $response->streamedContent();
    expect($csv)->toContain($res->reference)
        ->and($csv)->toContain("'=HYPERLINK(");
});

test('saved view CRUD requires settings.manage and scopes by property', function (): void {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $frontDesk = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);
    $manager = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Manager);

    $this->actingAs($frontDesk)
        ->post(route('reservations.views.store', ['property' => $propertyA]), [
            'name' => 'VIP Arrivals',
            'rule' => ReservationViewRule::Arrivals->value,
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('reservations.views.store', ['property' => $propertyA]), [
            'name' => 'VIP Arrivals',
            'rule' => ReservationViewRule::Arrivals->value,
            'date_offset_days' => 0,
            'date_span_days' => 7,
            'sort' => 'arrival',
        ])
        ->assertRedirect(route('reservations.index', ['property' => $propertyA]));

    $view = ReservationView::query()->where('property_id', $propertyA->id)->where('name', 'VIP Arrivals')->firstOrFail();

    $foreignView = ReservationView::factory()->for($propertyB)->create();
    $this->actingAs($manager)
        ->delete(route('reservations.views.destroy', ['property' => $propertyA, 'reservationView' => $foreignView]))
        ->assertNotFound();

    $this->actingAs($manager)
        ->delete(route('reservations.views.destroy', ['property' => $propertyA, 'reservationView' => $view]))
        ->assertRedirect(route('reservations.index', ['property' => $propertyA]));

    expect(ReservationView::query()->whereKey($view->id)->exists())->toBeFalse();
});

test('reservation list query count stays fixed as rows grow', function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    BusinessDate::factory()->for($property)->create(['date' => '2026-12-20', 'status' => 'open']);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $roomType = RoomType::factory()->for($property)->create();
    $plan = RatePlan::factory()->for($property)->create();
    $source = BookingSource::factory()->for($property)->create();

    for ($i = 0; $i < 3; $i++) {
        createListedReservation($property, $roomType, $plan, $source, '2026-12-20', '2026-12-22');
    }

    // Warm permission cache before comparing query counts across row sizes
    $this->actingAs($frontDesk)
        ->get(route('reservations.index', ['property' => $property]))
        ->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($frontDesk)
        ->get(route('reservations.index', ['property' => $property]))
        ->assertOk();
    $smallCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    for ($i = 0; $i < 10; $i++) {
        createListedReservation($property, $roomType, $plan, $source, '2026-12-20', '2026-12-22');
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($frontDesk)
        ->get(route('reservations.index', ['property' => $property]))
        ->assertOk();
    $largeCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($largeCount)->toBe($smallCount);
});
