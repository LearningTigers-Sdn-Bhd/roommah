<?php

declare(strict_types=1);

use App\Data\Reports\ReportFilters;
use App\Data\Reports\UnitStayRow;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Tag;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use App\Models\Rooms\RoomBlock;
use App\Services\Reports\ArrivalsReport;
use App\Services\Reports\CheckedOutReport;
use App\Services\Reports\DailyOverview;
use App\Services\Reports\DeparturesReport;
use App\Services\Reports\HouseStatusReport;
use App\Services\Reports\InHouseReport;
use App\Services\Reports\UnitReportRows;
use Carbon\CarbonImmutable;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;
use Tests\Support\ReportsTestHelper;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 12:00', 'Asia/Kuala_Lumpur'));
});

function reportRequest(Property $property, string $report, string $from, string $to): string
{
    return route('reports.show', ['property' => $property->code, 'report' => $report]).'?'.http_build_query(['from' => $from, 'to' => $to]);
}

function filters(string $from, string $to): ReportFilters
{
    return new ReportFilters(from: $from, to: $to);
}

test('arrivals lists confirmed and checked-in units only', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $confirmed = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-12', $context['room101'], status: UnitStatus::Confirmed);
    FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-12', status: UnitStatus::Cancelled);
    FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-12', status: UnitStatus::NoShow);
    $checkedIn = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-12', $context['room102'], status: UnitStatus::CheckedIn);

    $rows = app(ArrivalsReport::class)->rows($context['property'], filters('2026-06-10', '2026-06-10'));

    expect(array_map(static fn ($row): int => $row->key, $rows))->toEqualCanonicalizing([$confirmed['unit']->id, $checkedIn['unit']->id]);
});

test('departures lists units departing in the range with the last night room', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $unit = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-08', '2026-06-10', $context['room101'], status: UnitStatus::CheckedIn);
    $unit['unit']->forceFill(['departure_time' => '14:00'])->save();

    $rows = app(DeparturesReport::class)->rows($context['property'], filters('2026-06-10', '2026-06-10'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->departure_time)->toBe('14:00')
        ->and($rows[0]->room)->toBe('101');
});

test('in-house counts the arrival day and not the departure day, and lists a day use on its date', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-09', '2026-06-10', status: UnitStatus::CheckedIn);
    $staying = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-12', $context['room101'], status: UnitStatus::CheckedIn);
    $confirmed = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-12', status: UnitStatus::Confirmed);

    $dayUse = ReservationUnit::factory()->for($context['property'])->for($staying['reservation'])->create([
        'room_type_id' => $context['roomType']->id,
        'rate_plan_id' => $context['ratePlan']->id,
        'stay_type' => StayType::DayUse,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-10',
        'status' => UnitStatus::CheckedIn,
        'checked_in_at' => now(),
        'adults' => 1,
        'children' => 0,
    ]);
    UnitDayUse::factory()->for($dayUse)->create(['date' => '2026-06-10', 'starts_at' => '10:00', 'ends_at' => '14:00', 'hours' => 4, 'amount' => '80.00']);

    $rows = app(InHouseReport::class)->rows($context['property'], filters('2026-06-10', '2026-06-10'));

    expect(array_map(static fn ($row): int => $row->key, $rows))->toEqualCanonicalizing([$staying['unit']->id, $dayUse->id])
        ->and($confirmed['unit']->id)->not->toBeIn(array_map(static fn ($row): int => $row->key, $rows));

    $dayUseRow = collect($rows)->firstWhere('key', $dayUse->id);
    expect($dayUseRow->stay_label)->toBe('Day use · 10:00–14:00')
        ->and($dayUseRow->nights)->toBe(0);
});

test('checked out lists a checked-out unit by its departure date with the check-out time', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $unit = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-08', '2026-06-10', $context['room101'], status: UnitStatus::CheckedIn);
    $unit['unit']->forceFill(['status' => UnitStatus::CheckedOut, 'checked_out_at' => CarbonImmutable::parse('2026-06-10 03:30', 'UTC')])->save();

    $rows = app(CheckedOutReport::class)->rows($context['property'], filters('2026-06-10', '2026-06-10'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->checked_out_at)->toBe('2026-06-10 11:30')
        ->and($rows[0]->room)->toBe('101');
});

test('an early check-out moves the departure date so the unit leaves the old range', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $unit = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-08', '2026-06-12', $context['room101'], status: UnitStatus::CheckedIn);
    $unit['unit']->forceFill(['departure_date' => '2026-06-09', 'status' => UnitStatus::CheckedOut, 'checked_out_at' => CarbonImmutable::parse('2026-06-09 09:00', 'Asia/Kuala_Lumpur')])->save();

    expect(app(DeparturesReport::class)->rows($context['property'], filters('2026-06-11', '2026-06-12')))->toBe([])
        ->and(app(CheckedOutReport::class)->rows($context['property'], filters('2026-06-09', '2026-06-09')))->toHaveCount(1);
});

test('a multi-unit booking shows its reservation money on every row and the total counts it once', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $first = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-12', $context['room101'], status: UnitStatus::Confirmed);
    $second = ReservationUnit::factory()->for($context['property'])->for($first['reservation'])->create([
        'room_type_id' => $context['roomType']->id,
        'rate_plan_id' => $context['ratePlan']->id,
        'stay_type' => StayType::Overnight,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-12',
        'status' => UnitStatus::Confirmed,
        'adults' => 1,
        'children' => 0,
    ]);
    foreach (['2026-06-10', '2026-06-11'] as $date) {
        DB::table('unit_nights')->insert([
            'reservation_unit_id' => $second->id,
            'date' => $date,
            'rate_plan_id' => $context['ratePlan']->id,
            'room_id' => null,
            'bed_id' => null,
            'base_amount' => '200.00',
            'extra_amount' => '0.00',
            'supplement_amount' => '0.00',
            'discount_amount' => '0.00',
            'override_amount' => null,
            'amount' => '200.00',
        ]);
    }
    $folio = Folio::factory()->for($context['property'])->create(['reservation_id' => $first['reservation']->id]);
    FolioLine::factory()->for($folio)->create(['property_id' => $context['property']->id, 'kind' => 'charge', 'amount' => '800.00', 'unit_amount' => '800.00', 'posting_date' => '2026-06-10', 'service_date' => '2026-06-10']);

    $rows = app(ArrivalsReport::class)->rows($context['property'], filters('2026-06-10', '2026-06-10'));
    $totals = app(ArrivalsReport::class)->totals($rows);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->total)->toBe('800.00')
        ->and($rows[1]->total)->toBe('800.00')
        ->and($totals->figures['total'])->toBe('800.00')
        ->and($totals->figures['nights'])->toBe(4);
});

test('the daily report overview reconciles with the ledger and the completed payments', function (): void {
    $context = ReportsTestHelper::propertyWithArrivals(1);
    $property = $context['property'];
    $unit = $context['units'][0];
    $folio = Folio::factory()->for($property)->create(['reservation_id' => $unit->reservation_id]);
    $charge = FolioLine::factory()->for($folio)->create(['property_id' => $property->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00', 'posting_date' => '2026-06-10', 'service_date' => '2026-06-10']);
    FolioLine::factory()->for($folio)->create(['property_id' => $property->id, 'kind' => 'adjustment', 'amount' => '-20.00', 'unit_amount' => '-20.00', 'posting_date' => '2026-06-10', 'service_date' => '2026-06-10', 'parent_line_id' => $charge->id]);
    FolioLine::factory()->for($folio)->create(['property_id' => $property->id, 'kind' => 'tax', 'amount' => '11.20', 'unit_amount' => '11.20', 'posting_date' => '2026-06-10', 'service_date' => '2026-06-10', 'parent_line_id' => $charge->id]);
    FolioLine::factory()->for($folio)->create(['property_id' => $property->id, 'kind' => 'payment', 'amount' => '-100.00', 'unit_amount' => '-100.00', 'posting_date' => '2026-06-10', 'service_date' => '2026-06-10']);

    $cards = app(DailyOverview::class)->forRange($property, CarbonImmutable::parse('2026-06-10'), CarbonImmutable::parse('2026-06-10'));

    expect($cards['bookings'])->toBe(1)
        ->and($cards['charges'])->toBe('211.20')
        ->and($cards['adjustments'])->toBe('-20.00')
        ->and($cards['net'])->toBe('191.20')
        ->and($cards['movements'])->toBe(0);
});

test('the guest list page sends a count for every tab and the open tab rows', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(2)['property'];
    $user = PropertyTestHelper::addStaff($property);

    $this->actingAs($user)->get(route('reports.guest-list', ['property' => $property->code]).'?from=2026-06-10&to=2026-06-10&tab=arrivals')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reports/guest-list')
            ->where('tab', 'arrivals')
            ->where('pagination.total', 2)
            ->where('tabs.0.count', 2)
            ->where('tabs.2.count', 0));
});

test('the daily report page sends the overview cards', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(1)['property'];
    $user = PropertyTestHelper::addStaff($property);

    $this->actingAs($user)->get(route('reports.daily-report', ['property' => $property->code]).'?from=2026-06-10&to=2026-06-10')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reports/daily-report')
            ->where('overview.charges', '0.00')
            ->where('overview.from', '2026-06-10'));
});

test('an export of selected rows contains only those rows', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(2)['property'];
    $user = PropertyTestHelper::addStaff($property);
    $rows = app(ArrivalsReport::class)->rows($property, filters('2026-06-10', '2026-06-10'));

    $response = $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $property->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'csv',
        'rowKeys' => [(string) $rows[1]->key],
    ]);

    $response->assertOk();
    $csv = $response->streamedContent();
    expect(substr_count(trim($csv), "\n"))->toBe(2)
        ->and($csv)->toContain((string) $rows[1]->reservation);
});

test('a row key of another property is ignored by the export', function (): void {
    $first = ReportsTestHelper::propertyWithArrivals(1)['property'];
    $second = ReportsTestHelper::propertyWithArrivals(1)['property'];
    $user = PropertyTestHelper::addStaff($first);
    $otherKey = (int) app(ArrivalsReport::class)->rows($second, filters('2026-06-10', '2026-06-10'))[0]->key;

    $response = $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $first->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'csv',
        'rowKeys' => [$otherKey],
    ]);

    $response->assertOk();
    $csv = trim($response->streamedContent());
    expect(substr_count($csv, "\n"))->toBe(1)
        ->and($csv)->toStartWith('"Reservation no.",Guest,Arrival');
});

test('the unit reports keep a fixed query count as the rows grow', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(25)['property'];
    $user = PropertyTestHelper::addStaff($property);

    // A returning user: the one-off write that remembers a newly opened property is not part of the page.
    $user->forceFill(['last_property_id' => $property->id])->save();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($user)->get(reportRequest($property, 'arrivals', '2026-06-10', '2026-06-10'))->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBeLessThan(40);
});

test('the unit report money totals count each reservation once', function (): void {
    $row = static fn (int $key, string $reservation, string $total): UnitStayRow => new UnitStayRow(
        key: $key, reservation: $reservation, guest: 'Guest', phone: null, arrival: '2026-06-10', arrival_time: '15:00',
        departure: '2026-06-12', departure_time: '12:00', checked_out_at: null, nights: 2, stay_label: null,
        room_type: 'Deluxe', room: '101', unit: 'Deluxe / 101', guests: '2 / 0', adults: 2, children: 0,
        company: null, status: 'Confirmed', rate_plan: 'BAR', source: 'Direct', market_segment: null,
        sales_person: null, booked_by: null, housekeeping_remarks: null, dietary_remarks: null,
        rate: '200.00', total: $total, paid: '0.00', billed: '0.00', balance: $total,
    );

    $totals = app(UnitReportRows::class)->totalFigures([
        $row(1, 'RES-1', '800.00'),
        $row(2, 'RES-1', '800.00'),
        $row(3, 'RES-2', '300.00'),
    ]);

    expect($totals['total'])->toBe('1100.00')
        ->and($totals['balance'])->toBe('1100.00');
});

test('the house status report groups the day by time and keeps its order', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $out = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-08', '2026-06-10', $context['room101'], status: UnitStatus::CheckedIn);
    $out['unit']->forceFill(['departure_time' => '11:30'])->save();
    $in = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-12', $context['room102'], status: UnitStatus::Confirmed);
    $in['unit']->forceFill(['arrival_time' => '15:00'])->save();

    $rows = app(HouseStatusReport::class)->rows($context['property'], filters('2026-06-10', '2026-06-10'));

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->group)->toBe('Out · 11:30')
        ->and($rows[0]->room)->toBe('101')
        ->and($rows[1]->group)->toBe('In · 15:00')
        ->and($rows[1]->room)->toBe('102')
        ->and($rows[1]->pax)->toBe(2);
});

test('the house status report flags a tour leader and prints the owner-use block', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $unit = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-09', '2026-06-11', $context['room101'], status: UnitStatus::CheckedIn);
    $tag = Tag::factory()->for($context['property'])->create(['name' => 'TL']);
    $unit['guest']->tags()->attach($tag->id);
    RoomBlock::factory()->for($context['property'])->for($context['room102'])->create([
        'reason' => RoomBlockReason::OwnerUse,
        'starts_on' => '2026-06-10',
        'ends_on' => '2026-06-10',
        'notes' => 'Owner stay',
    ]);

    $rows = app(HouseStatusReport::class)->rows($context['property'], filters('2026-06-10', '2026-06-10'));
    $unitRow = collect($rows)->firstWhere('key', 'unit:'.$unit['unit']->id);
    $blockRow = collect($rows)->firstWhere('group', 'Management');

    expect($unitRow->flags)->toBe(['TL'])
        ->and($unitRow->group)->toBe('OCC (stay-over)')
        ->and($blockRow->room)->toBe('102')
        ->and($blockRow->remark)->toBe('Owner stay');
});

test('invalid unit keys are rejected before the export queries the database', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(1)['property'];
    $user = PropertyTestHelper::addStaff($property);

    $this->actingAs($user)->postJson(route('reports.spreadsheet', ['property' => $property->code, 'report' => 'arrivals']), [
        'to' => '2026-06-10',
        'format' => 'csv',
        'rowKeys' => ['abc', '99999999999999999999', '1e99999999'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['rowKeys.0', 'rowKeys.1', 'rowKeys.2']);
});
