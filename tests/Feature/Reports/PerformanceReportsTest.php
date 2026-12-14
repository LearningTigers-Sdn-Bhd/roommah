<?php

declare(strict_types=1);

use App\Data\Reports\ReportFilters;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Reports\ReportGroup;
use App\Enums\Reservations\UnitStatus;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Services\Reports\BookingChangesReport;
use App\Services\Reports\BookingPerformanceReport;
use App\Services\Reports\ChargeForecast;
use App\Services\Reports\HistoryForecastReport;
use App\Services\Reports\Money;
use App\Services\Reports\OccupancyReport;
use App\Services\Reports\OnTheBooksReport;
use Carbon\CarbonImmutable;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-11 12:00', 'Asia/Kuala_Lumpur'));
});

function performanceFilters(string $from = '2026-06-10', string $to = '2026-06-10'): ReportFilters
{
    return new ReportFilters(from: $from, to: $to);
}

function postRoomRevenue(Property $property, string $date, string $amount): void
{
    $reservation = Reservation::factory()->for($property)->create();
    $folio = Folio::factory()->for($property)->create(['reservation_id' => $reservation->id]);
    $code = TransactionCode::query()->where('property_id', $property->id)->where('code', 'ROOM')->firstOrFail();
    FolioLine::factory()->for($folio)->create([
        'property_id' => $property->id,
        'transaction_code_id' => $code->id,
        'kind' => 'charge',
        'amount' => $amount,
        'unit_amount' => $amount,
        'posting_date' => $date,
        'service_date' => $date,
    ]);
}

/** @param array<string, mixed> $overrides */
function snapshot(Property $property, string $date, array $overrides = []): void
{
    $current = BusinessDate::query()->where('property_id', $property->id)->current()->firstOrFail();
    $currentDate = $current->date->toDateString();
    $current->forceFill(['date' => $date, 'status' => BusinessDateStatus::Auditing])->save();

    DB::table('daily_statistics')->insert([
        'property_id' => $property->id,
        'business_date' => $date,
        'rooms_available' => 0, 'rooms_sold' => 0, 'beds_available' => 0, 'beds_sold' => 0,
        'complimentary_sold' => 0, 'arrivals' => 0, 'departures' => 0, 'no_shows' => 0,
        'in_house_guests' => 0, 'in_house_adults' => 0, 'in_house_children' => 0,
        'day_use_sold' => 0, 'occupancy' => 0, 'room_revenue' => 0, 'adr' => 0, 'revpar' => 0,
        'day_use_revenue' => 0, 'created_at' => now(), 'updated_at' => now(),
        ...$overrides,
    ]);

    BusinessDate::query()->whereKey($current->id)->update(['status' => BusinessDateStatus::Closed->value, 'closed_at' => now()]);
    BusinessDate::factory()->for($property)->create([
        'date' => $currentDate,
        'status' => BusinessDateStatus::Open,
        'opened_at' => now(),
    ]);
}

test('occupancy reads the closed snapshot and works out the open date live', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    snapshot($property, '2026-06-10', ['rooms_available' => 2, 'rooms_sold' => 1, 'occupancy' => '50.00', 'adr' => '200.00', 'revpar' => '100.00', 'room_revenue' => '200.00', 'arrivals' => 1, 'in_house_guests' => 2, 'in_house_adults' => 2]);
    FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-11', '2026-06-13', $context['room101'], status: UnitStatus::CheckedIn);

    $rows = app(OccupancyReport::class)->rows($property, performanceFilters('2026-06-10', '2026-06-12'));

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->values()['occupancy'])->toBe('50.00')
        ->and($rows[1]->values()['date'])->toBe('2026-06-11')
        ->and($rows[1]->cells()['date'])->toContain('(live)');
});

test('a closed date with no snapshot is left out and a future date has no figures', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    BusinessDate::query()->where('property_id', $property->id)->update(['date' => '2026-06-11']);
    BusinessDate::factory()->for($property)->create([
        'date' => '2026-06-09',
        'status' => BusinessDateStatus::Closed,
        'opened_at' => CarbonImmutable::parse('2026-06-09 00:05:00', 'UTC'),
        'closed_at' => CarbonImmutable::parse('2026-06-10 00:05:00', 'UTC'),
    ]);

    $rows = app(OccupancyReport::class)->rows($property, performanceFilters('2026-06-09', '2026-06-14'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['date'])->toBe('2026-06-11');
});

test('occupancy, ADR and RevPAR exclude day use and the ADR leaves complimentary nights out', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    snapshot($property, '2026-06-10', [
        'rooms_available' => 4, 'rooms_sold' => 3, 'complimentary_sold' => 1,
        'occupancy' => '75.00', 'adr' => '100.00', 'revpar' => '50.00', 'room_revenue' => '200.00',
        'day_use_sold' => 1, 'day_use_revenue' => '80.00',
    ]);

    postRoomRevenue($property, '2026-06-10', '200.00');
    $rows = app(OccupancyReport::class)->rows($property, performanceFilters());
    $totals = app(OccupancyReport::class)->totals($rows);

    expect($rows[0]->values()['occupancy'])->toBe('75.00')
        ->and($rows[0]->values()['adr'])->toBe('100.00')
        ->and($rows[0]->values()['revpar'])->toBe('50.00')
        ->and($rows[0]->values()['day_use_sold'])->toBe(1)
        ->and($totals->figures['adr'])->toBe('100.00')
        ->and($totals->figures['revpar'])->toBe('50.00');
});

test('a date with no capacity works out zero without dividing by zero', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    snapshot($property, '2026-06-10');

    $rows = app(OccupancyReport::class)->rows($property, performanceFilters());

    expect($rows[0]->values()['occupancy'])->toBe('0.00')
        ->and($rows[0]->values()['adr'])->toBe('0.00')
        ->and($rows[0]->values()['revpar'])->toBe('0.00');
});

test('history and forecast separates actual, today and forecast, and a posted night is not forecast again', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    snapshot($property, '2026-06-10', ['rooms_available' => 2, 'rooms_sold' => 1, 'room_revenue' => '200.00', 'occupancy' => '50.00', 'adr' => '200.00', 'revpar' => '100.00', 'in_house_guests' => 2, 'in_house_adults' => 2]);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-11', '2026-06-13', $context['room101'], status: UnitStatus::CheckedIn, nightlyRate: '200.00');
    $night = UnitNight::query()->where('reservation_unit_id', $unit['unit']->id)->orderBy('date')->firstOrFail();
    $folio = Folio::factory()->for($property)->create(['reservation_id' => $unit['reservation']->id]);
    FolioLine::factory()->for($folio)->create([
        'property_id' => $property->id,
        'kind' => 'charge',
        'amount' => '200.00',
        'unit_amount' => '200.00',
        'posting_date' => '2026-06-11',
        'service_date' => '2026-06-11',
        'idempotency_key' => 'night:'.$night->id,
        'source_type' => 'unit_night',
        'source_id' => $night->id,
        'transaction_code_id' => TransactionCode::query()->where('property_id', $property->id)->where('code', 'ROOM')->value('id'),
    ]);

    $rows = app(HistoryForecastReport::class)->rows($property, performanceFilters('2026-06-10', '2026-06-12'));

    expect($rows)->toHaveCount(3)
        ->and($rows[0]->values()['basis'])->toBe('Actual')
        ->and($rows[1]->values()['basis'])->toBe('Today')
        ->and($rows[2]->values()['basis'])->toBe('Forecast')
        ->and($rows[2]->values()['receipts'])->toBe('');

    $forecast = app(ChargeForecast::class)->between($property, CarbonImmutable::parse('2026-06-11'), CarbonImmutable::parse('2026-06-12'));
    expect(Money::format($forecast['2026-06-11']['room'] ?? '0'))->toBe('0.00')
        ->and(Money::format($forecast['2026-06-12']['room'] ?? '0'))->toBe('200.00');
});

test('on the books counts the units that hold inventory and the group arrivals', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-11', '2026-06-12', $context['room101'], status: UnitStatus::Confirmed, nightlyRate: '200.00');
    $group = FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-11', '2026-06-12', $context['room102'], status: UnitStatus::Confirmed);
    $group['reservation']->forceFill(['group_name' => 'Wing A Tour'])->save();

    $rows = app(OnTheBooksReport::class)->rows($property, performanceFilters('2026-06-11', '2026-06-11'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['rooms_on_books'])->toBe(2)
        ->and($rows[0]->values()['arrivals'])->toBe(2)
        ->and($rows[0]->values()['group_arrivals'])->toBe(1)
        ->and($rows[0]->values()['room_revenue'])->toBe('400.00');
});

test('booking performance groups by room type and counts a multi-unit booking once', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    $first = FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-11', '2026-06-13', $context['room101'], status: UnitStatus::Confirmed, nightlyRate: '200.00');
    $secondType = RoomType::factory()->for($property)->create(['name' => 'Twin']);
    $second = ReservationUnit::factory()->for($property)->for($first['reservation'])->create([
        'room_type_id' => $secondType->id,
        'rate_plan_id' => $context['ratePlan']->id,
        'arrival_date' => '2026-06-11',
        'departure_date' => '2026-06-13',
        'status' => UnitStatus::Confirmed,
        'adults' => 1,
        'children' => 0,
    ]);

    foreach (['2026-06-11', '2026-06-12'] as $date) {
        DB::table('unit_nights')->insert([
            'reservation_unit_id' => $second->id,
            'date' => $date,
            'rate_plan_id' => $context['ratePlan']->id,
            'base_amount' => '100.00',
            'extra_amount' => '0.00',
            'supplement_amount' => '0.00',
            'discount_amount' => '0.00',
            'override_amount' => null,
            'amount' => '100.00',
        ]);
    }

    $rows = app(BookingPerformanceReport::class)->rows($property, performanceFilters('2026-06-11', '2026-06-11'));
    $totals = app(BookingPerformanceReport::class)->totals($rows);

    expect($rows)->toHaveCount(2)
        ->and($totals->figures['bookings'])->toBe(1)
        ->and($totals->figures['room_nights'])->toBe(4)
        ->and($totals->figures['revenue'])->toBe('600.00');
});

test('booking changes lists a new booking, a cancellation and a no-show with their sign', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    $new = FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-20', '2026-06-22', status: UnitStatus::Confirmed, nightlyRate: '200.00');
    $cancelled = FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-20', '2026-06-22', status: UnitStatus::Cancelled, nightlyRate: '200.00');
    $missed = FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-20', '2026-06-22', status: UnitStatus::NoShow, nightlyRate: '200.00');
    DB::table('reservation_units')->whereIn('id', [$cancelled['unit']->id, $missed['unit']->id])->update(['created_at' => '2026-06-01 04:00:00']);

    foreach ([[$cancelled, 'reservation.unit_cancelled'], [$missed, 'reservation.unit_no_show']] as [$unit, $event]) {
        $id = activity()->performedOn($unit['reservation'])->event($event)->withProperties([
            'property_id' => $property->id,
            'reservation_unit_id' => $unit['unit']->id,
            'reason' => 'Guest request',
        ])->log($event)->id;
        DB::table('activity_log')->where('id', $id)->update([
            'property_id' => $property->id,
            'created_at' => '2026-06-11 04:00:00',
            'updated_at' => '2026-06-11 04:00:00',
        ]);
    }

    $rows = app(BookingChangesReport::class)->rows($property, performanceFilters('2026-06-11', '2026-06-11'));
    $totals = app(BookingChangesReport::class)->totals($rows);

    expect($rows)->toHaveCount(3)
        ->and(collect($rows)->map(static fn ($row): string => $row->values()['kind'])->all())->toEqualCanonicalizing(['New booking', 'Cancellation', 'No-show'])
        ->and(collect($rows)->mapWithKeys(fn ($row) => [$row->values()['kind'] => $row->values()['nights_change']])->all())
        ->toMatchArray(['New booking' => 2, 'Cancellation' => -2, 'No-show' => -2])
        ->and($totals->figures['nights_change'])->toBe(-2)
        ->and($totals->figures['revenue_change'])->toBe('-400.00')
        ->and($new['unit']->id)->toBeInt();
});

test('the occupancy chart adds up to the table revenue', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    snapshot($property, '2026-06-10', ['rooms_available' => 2, 'rooms_sold' => 1, 'occupancy' => '50.00', 'adr' => '200.00', 'revpar' => '100.00', 'room_revenue' => '200.00', 'in_house_guests' => 2, 'in_house_adults' => 2]);
    postRoomRevenue($property, '2026-06-10', '200.00');

    $report = app(OccupancyReport::class);
    $filters = performanceFilters();
    $rows = $report->rows($property, $filters);
    $chart = $report->chart($property, $filters, $rows);
    $revenue = collect($chart['series'])->firstWhere('key', 'revenue')['points'][0]['value'];

    expect($revenue)->toBe('200.00')
        ->and($report->totals($rows)->figures['revenue'])->toBe('200.00');
});

test('the performance reports keep a fixed query count over a long range', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    $user = PropertyTestHelper::addStaff($property);

    foreach (['occupancy', 'history-forecast', 'on-the-books', 'booking-changes', 'booking-performance'] as $report) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get(route('reports.show', ['property' => $property->code, 'report' => $report]).'?from=2026-06-01&to=2026-08-31')->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($queries)->toBeLessThan(60);
    }
});

test('a booking performance tab requires a group of the report', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    $user = PropertyTestHelper::addStaff($property);

    $this->actingAs($user)->getJson(route('reports.show', ['property' => $property->code, 'report' => 'booking-performance']).'?from=2026-06-11&to=2026-06-11&group=month')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('group');

    $this->actingAs($user)->get(route('reports.show', ['property' => $property->code, 'report' => 'booking-performance']).'?from=2026-06-11&to=2026-06-11&group=source')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('report', 'booking-performance'));
});

test('monthly chart uses weighted ratios and the closed complimentary snapshot', function (): void {
    $property = FrontDeskTestHelper::setupProperty('2026-06-11')['property'];
    snapshot($property, '2026-06-09', ['rooms_available' => 4, 'rooms_sold' => 2, 'complimentary_sold' => 1]);
    snapshot($property, '2026-06-10', ['rooms_available' => 2, 'rooms_sold' => 1]);
    postRoomRevenue($property, '2026-06-09', '100.00');
    postRoomRevenue($property, '2026-06-10', '200.00');
    $filters = performanceFilters('2026-01-01', '2026-06-10');

    foreach ([OccupancyReport::class, HistoryForecastReport::class] as $class) {
        $report = app($class);
        $rows = $report->rows($property, $filters);
        $series = collect($report->chart($property, $filters, $rows)['series'])->keyBy('key');
        expect((string) $series['occupancy']['points'][0]['value'])->toBe('50.00')
            ->and((string) $series['adr']['points'][0]['value'])->toBe('150.00')
            ->and((string) $series['revpar']['points'][0]['value'])->toBe('50.00')
            ->and($report->totals($rows)->figures['adr'])->toBe('150.00');
    }
});

test('booking date and lead time use the local day and selected rows determine totals', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $ctx['property'];
    $property->settings()->update(['time_zone' => 'Asia/Kuala_Lumpur']);
    $property->unsetRelation('settings');

    foreach (['2026-06-09 17:00:00', '2026-06-10 16:30:00'] as $created) {
        $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-12', '2026-06-14', status: UnitStatus::Confirmed);
        DB::table('reservations')->where('id', $unit['reservation']->id)->update(['created_at' => $created]);
    }

    $filters = new ReportFilters('2026-06-10', '2026-06-11', ReportGroup::BookingDate);
    $report = app(BookingPerformanceReport::class);
    $rows = $report->rows($property, $filters);
    expect($rows)->toHaveCount(2);
    $selected = $report->rows($property, $filters, [$rows[0]->key]);
    expect($report->totals($selected)->figures['bookings'])->toBe(1)
        ->and($report->totals($rows)->figures['bookings'])->toBe(2)
        ->and(array_column(array_map(fn ($row) => $row->values(), $rows), 'lead_time', 'group'))
        ->toMatchArray(['10 Jun 2026' => 2, '11 Jun 2026' => 1]);
});

test('another property cannot change any of the five performance reports', function (): void {
    $first = FrontDeskTestHelper::setupProperty('2026-06-11');
    $other = FrontDeskTestHelper::setupProperty('2026-06-11');
    $filters = performanceFilters('2026-06-11', '2026-06-13');
    $reports = [OccupancyReport::class, HistoryForecastReport::class, OnTheBooksReport::class, BookingChangesReport::class, BookingPerformanceReport::class];
    $read = static fn (string $report): array => array_map(
        static fn ($row): array => $row->values(),
        app($report)->rows($first['property'], $filters),
    );
    $before = array_map($read, $reports);

    FrontDeskTestHelper::createOvernightUnit($other['property'], $other['roomType'], $other['ratePlan'], $other['source'], '2026-06-11', '2026-06-13', $other['room101'], status: UnitStatus::CheckedIn);
    postRoomRevenue($other['property'], '2026-06-11', '9876.54');

    foreach ($reports as $index => $report) {
        expect($read($report))->toBe($before[$index]);
    }
});
