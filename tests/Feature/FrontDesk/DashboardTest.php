<?php

declare(strict_types=1);

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\FrontDesk\PerformancePreset;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomStatus;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\FrontDesk\Dashboard\DashboardAlert;
use App\Services\FrontDesk\Dashboard\DashboardTiles;
use App\Services\FrontDesk\Dashboard\DashboardTodo;
use App\Services\FrontDesk\Performance\AuditedDailyStatsProvider;
use App\Services\FrontDesk\Performance\ChannelMixMetrics;
use App\Services\FrontDesk\Performance\DailyStatRow;
use App\Services\FrontDesk\Performance\LeadTimeMetrics;
use App\Services\FrontDesk\Performance\OccupancyAdrRevparCalculator;
use App\Services\FrontDesk\Performance\PerformancePeriod;
use App\Services\FrontDesk\Performance\PerformanceSummary;
use App\Services\FrontDesk\Performance\ShareRounder;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo('2026-06-15 10:00:00');
});

/**
 * @param  list<string>  $permissions
 */
function makeDashboardStaff(Property $property, array $permissions): User
{
    $role = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'Dash '.Str::random(6),
        'guard_name' => 'web',
    ]);
    $role->syncPermissions($permissions);

    return PropertyTestHelper::addStaff($property, $role);
}

test('dashboard enforces permissions, falls back to Today without reports.view, and isolates properties', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-15');
    $other = FrontDeskTestHelper::setupProperty('2026-06-15');

    $noAccess = makeDashboardStaff($ctx['property'], [PermissionEnum::GuestsView->value]);
    $this->actingAs($noAccess)
        ->get(route('front-desk.dashboard', ['property' => $ctx['property']]))
        ->assertForbidden();

    // Staff with front-desk.view only (no reports.view) visiting ?tab=performance gets Today tab.
    $frontDeskOnly = makeDashboardStaff($ctx['property'], [PermissionEnum::FrontDeskView->value, PermissionEnum::ReservationsView->value]);
    $this->actingAs($frontDeskOnly)
        ->get(route('front-desk.dashboard', ['property' => $ctx['property'], 'tab' => 'performance']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tab', 'today')
            ->where('canViewPerformance', false)
            ->missing('performance')
            ->has('tiles')
            ->where('tiles.month', null));

    $this->get(route('front-desk.dashboard', ['property' => $ctx['property'], 'tab' => ['invalid']]))
        ->assertOk();

    $this->get(route('property.dashboard', $ctx['property']))
        ->assertInertia(fn ($page) => $page->component('property/dashboard')
            ->where('tab', 'today')->has('todo')->has('tiles')->missing('performance'));

    // Owner with reports.view defaults to Performance tab and is blocked from foreign property (404).
    $owner = PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner);
    $this->actingAs($owner)->get(route('reservations.new', ['property' => $ctx['property'], 'walk_in' => 1]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('sources.0.is_walk_in', true));
    $this->actingAs($owner)
        ->get(route('front-desk.dashboard', ['property' => $ctx['property']]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tab', 'performance')
            ->where('canViewPerformance', true)
            ->has('performance'));

    $this->actingAs($owner)
        ->get(route('front-desk.dashboard', ['property' => $other['property']]))
        ->assertNotFound();
});

test('today lists only this property’s new bookings and protects guest names', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-15');
    $property = $ctx['property'];
    foreach ([$ctx, FrontDeskTestHelper::setupProperty('2026-06-15')] as $world) {
        FrontDeskTestHelper::createOvernightUnit($world['property'], $world['roomType'], $world['ratePlan'], $world['source'], '2026-06-18', '2026-06-20');
    }
    $url = route('property.dashboard', $property);
    $grants = [PermissionEnum::FrontDeskView->value, PermissionEnum::ReservationsView->value];
    $this->actingAs(makeDashboardStaff($property, $grants))->get($url)->assertInertia(fn ($page) => $page
        ->where('tiles.new_bookings.reservations', 1)->has('tiles.new_bookings.rows', 1)
        ->where('tiles.new_bookings.rows.0.arrival', '2026-06-18')->where('tiles.new_bookings.rows.0.guest', null));
    $this->actingAs(makeDashboardStaff($property, [...$grants, PermissionEnum::GuestsView->value]))->get($url)
        ->assertInertia(fn ($page) => $page->where('tiles.new_bookings.rows.0.guest', 'Aisha Rahman'));
    $this->actingAs(makeDashboardStaff($property, [PermissionEnum::FrontDeskView->value]))->get($url)
        ->assertInertia(fn ($page) => $page->where('tiles.new_bookings', null));
});

test('operational dashboard counts arrivals, departures, in-house, group bookings, day-use, readiness, and pending vs overdue audit', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-15');
    $property = $ctx['property'];
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    setPermissionsTeamId($property->id);

    // Group reservation with 2 arriving units today.
    $g1 = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-15', '2026-06-17', $ctx['room101']);
    $g2 = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-15', '2026-06-17', $ctx['room102']);
    $g2['unit']->reservation_id = $g1['reservation']->id;
    $g2['unit']->save();
    $g2['reservation']->delete();

    // Checked-in unit departing today + overdue checked-in unit departing yesterday.
    $r3 = Room::factory()->for($property)->for($ctx['roomType'])->create(['number' => '103']);
    $r4 = Room::factory()->for($property)->for($ctx['roomType'])->create(['number' => '104']);
    FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-13', '2026-06-15', $r3, status: UnitStatus::CheckedIn);
    FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-12', '2026-06-14', $r4, status: UnitStatus::CheckedIn);

    // Day-use arriving and departing today.
    $duRes = Reservation::factory()->for($property)->create(['booking_source_id' => $ctx['source']->id]);
    ReservationUnit::factory()->for($property)->for($duRes)->create([
        'room_type_id' => $ctx['roomType']->id,
        'rate_plan_id' => $ctx['ratePlan']->id,
        'stay_type' => StayType::DayUse,
        'arrival_date' => '2026-06-15',
        'departure_date' => '2026-06-15',
        'status' => UnitStatus::Confirmed,
    ]);

    // Blocked dirty room must count as Blocked, NOT Dirty.
    RoomStatus::query()->updateOrCreate(['room_id' => $ctx['room101']->id], ['status' => HousekeepingStatus::Dirty]);
    RoomBlock::factory()->for($property)->create([
        'room_id' => $ctx['room101']->id,
        'starts_on' => '2026-06-15',
        'ends_on' => '2026-06-16',
        'reason' => RoomBlockReason::Maintenance,
    ]);

    $tiles = app(DashboardTiles::class)->forDate($property, CarbonImmutable::parse('2026-06-15'), true, true);
    expect($tiles['arrivals'])->toBe(['remaining' => 3, 'total' => 3]); // 2 group + 1 day-use
    expect($tiles['departures'])->toBe(['remaining' => 1, 'total' => 2]); // 1 checked-in + 1 confirmed day-use
    expect($tiles['in_house'])->toBe(2);
    expect($tiles['room_readiness']['blocked'])->toBe(1);
    expect($tiles['room_readiness']['dirty'])->toBe(0);

    // To-Do groups the 2-room arrival into 1 row, ordered: overdue -> arrivals -> departures.
    $todo = app(DashboardTodo::class)->forDate($property, CarbonImmutable::parse('2026-06-15'), $owner);
    expect($todo['items'][0]['kind'])->toBe('overdue');
    $groupRow = collect($todo['items'])->firstWhere('reservation_id', $g1['reservation']->id);
    expect($groupRow['unit_count'])->toBe(2);

    // Pending audit (business date 1 day behind) vs overdue audit (>1 day behind).
    $alert = app(DashboardAlert::class);
    expect($alert->forProperty($property)['audit_state'])->toBe('current');

    BusinessDate::query()->where('property_id', $property->id)->update(['date' => '2026-06-14', 'status' => BusinessDateStatus::Open]);
    expect($alert->forProperty($property)['audit_state'])->toBe('pending');

    BusinessDate::query()->where('property_id', $property->id)->update(['date' => '2026-06-12', 'status' => BusinessDateStatus::Open]);
    expect($alert->forProperty($property)['audit_state'])->toBe('overdue');
});

test('OccupancyAdrRevparCalculator aggregates from totals, handles complimentary stays, zero availability, and missing stats', function (): void {
    $calc = app(OccupancyAdrRevparCalculator::class);

    // Two days with unequal available inventory:
    // Day 1: 10 avail, 10 sold (100%), 8 paid (2 comp), revenue 1600 -> ADR 200, RevPAR 160
    // Day 2: 30 avail, 6 sold (20%), 6 paid, revenue 1200 -> ADR 200, RevPAR 40
    // Average of daily occ % would be 60%, WRONG! True aggregate occ = 16 / 40 = 40.0%.
    $rows = [
        new DailyStatRow('2026-06-10', availableUnits: 10, soldUnits: 10, paidSoldUnits: 8, roomRevenue: BigDecimal::of('1600.00')),
        new DailyStatRow('2026-06-11', availableUnits: 30, soldUnits: 6, paidSoldUnits: 6, roomRevenue: BigDecimal::of('1200.00')),
    ];

    $agg = $calc->aggregate($rows);
    expect($agg['occupancy_percent'])->toBe(40.0);
    expect($agg['adr'])->toBe('200.00'); // 2800 / 14 paid units (excludes 2 comp!)
    expect($agg['revpar'])->toBe('70.00'); // 2800 / 40 available units

    // Zero availability & no paid units return null (never 0 or division-by-zero).
    $empty = $calc->aggregate([]);
    expect($empty['occupancy_percent'])->toBeNull();
    expect($empty['adr'])->toBeNull();
    expect($empty['revpar'])->toBeNull();

    $compOnly = $calc->aggregate([
        new DailyStatRow('2026-06-12', availableUnits: 10, soldUnits: 2, paidSoldUnits: 0, roomRevenue: BigDecimal::zero()),
    ]);
    expect($compOnly['occupancy_percent'])->toBe(20.0);
    expect($compOnly['adr'])->toBeNull();
    expect($compOnly['revpar'])->toBe('0.00');

    // Comparison deltas from unrounded totals.
    $prev = $calc->aggregate([
        new DailyStatRow('2026-06-08', availableUnits: 40, soldUnits: 12, paidSoldUnits: 12, roomRevenue: BigDecimal::of('2400.00')),
    ]);
    $delta = $calc->compare($agg, $prev);
    expect($delta['occupancy_points'])->toBe(10.0); // 40.0 - 30.0
    expect($delta['adr_percent'])->toBe(0.0); // 200 vs 200
});

test('performance period, lead time, channel mix, share rounding, and missing audited stats follow exact rules', function (): void {
    // 31 Oct -> September clamping (30 Sep) & 12 months -> same range 1 year earlier.
    $oct31 = PerformancePeriod::forPreset(PerformancePreset::Month, CarbonImmutable::parse('2026-10-31'));
    expect($oct31->from->toDateString())->toBe('2026-10-01');
    expect($oct31->to->toDateString())->toBe('2026-10-31');
    expect($oct31->previousFrom->toDateString())->toBe('2026-09-01');
    expect($oct31->previousTo->toDateString())->toBe('2026-09-30');

    $twelve = PerformancePeriod::forPreset(PerformancePreset::TwelveMonths, CarbonImmutable::parse('2026-10-18'));
    expect($twelve->from->toDateString())->toBe('2025-11-01');
    expect($twelve->to->toDateString())->toBe('2026-10-18');
    expect($twelve->previousFrom->toDateString())->toBe('2024-11-01');
    expect($twelve->previousTo->toDateString())->toBe('2025-10-18');

    // ShareRounder sums to exactly 100% with deterministic tie-breaking.
    $rounder = new ShareRounder;
    expect($rounder->percentages([1, 1, 1]))->toBe([34, 33, 33]);
    expect(array_sum($rounder->percentages([1, 1, 1])))->toBe(100);
    expect($rounder->percentages([0, 0]))->toBe([0, 0]);

    // Lead time & channel mix on real DB fixtures.
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-15');
    $property = $ctx['property'];
    $agentSource = BookingSource::factory()->for($property)->create(['name' => 'Phone Direct', 'type' => BookingSourceType::Direct]);
    $company = Company::factory()->for($property)->create(['name' => 'Acme Corp']);

    // 1. Direct booking created 10 days before arrival (counted in lead time + channel mix).
    $this->travelTo('2026-06-05 10:00:00');
    $s1 = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-15', '2026-06-17', $ctx['room101']);
    $s1['reservation']->update(['company_id' => $company->id]);

    // 2. Walk-in booking (excluded from lead time, INCLUDED in channel mix).
    $this->travelTo('2026-06-15 10:00:00');
    FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['walkInSource'], '2026-06-15', '2026-06-16', $ctx['room102']);

    // 3. Cancelled OTA booking (excluded from BOTH lead time and channel mix).
    $r3 = Room::factory()->for($property)->for($ctx['roomType'])->create(['number' => '103']);
    FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $agentSource, '2026-06-15', '2026-06-16', $r3, status: UnitStatus::Cancelled);

    $lead = app(LeadTimeMetrics::class)->forRange($property, CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-15'));
    expect($lead['counted_units'])->toBe(1);
    expect($lead['average_days'])->toBe(10);
    expect(array_sum(array_column($lead['buckets'], 'share')))->toBe(100);

    $mix = app(ChannelMixMetrics::class)->forRange($property, CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-15'));
    expect($mix['total_nights'])->toBe(2); // 1 night of s1 on Jun 15 + 1 night of walk-in on Jun 15
    expect(array_sum(array_column($mix['by_source'], 'share')))->toBe(100);
    expect(array_sum(array_column($mix['by_type'], 'share')))->toBe(100);
    expect($mix['by_company'][0]['name'])->toBe('Acme Corp');

    // Missing audited stats (Phase 13 deferred) surface as null KPIs, never fabricated zeros.
    $period = PerformancePeriod::forPreset(PerformancePreset::Month, CarbonImmutable::parse('2026-06-15'));
    $summary = app(PerformanceSummary::class)->forPeriod($property, $period);
    expect($summary['has_audited_stats'])->toBeFalse();
    expect($summary['kpis']['occupancy_percent'])->toBeNull();
    expect($summary['kpis']['adr'])->toBeNull();
    expect($summary['kpis']['revpar'])->toBeNull();
});

test('dashboard and performance query counts remain fixed regardless of volume and period length', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-15');
    $property = $ctx['property'];
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    setPermissionsTeamId($property->id);

    // Bind a stub provider returning constant in-memory rows so query count measures DB work cleanly.
    app()->bind(AuditedDailyStatsProvider::class, static fn (): AuditedDailyStatsProvider => new class implements AuditedDailyStatsProvider
    {
        public function forRange(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
        {
            return [
                $to->toDateString() => new DailyStatRow($to->toDateString(), 10, 5, 5, BigDecimal::of('1000.00')),
            ];
        }

        public function earliestDate(Property $property): ?CarbonImmutable
        {
            return CarbonImmutable::parse('2025-01-01');
        }
    });

    $perf = app(PerformanceSummary::class);
    $measurePerf = static function (PerformancePreset $preset) use ($perf, $property): int {
        $period = PerformancePeriod::forPreset($preset, CarbonImmutable::parse('2026-06-15'));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $perf->forPeriod($property, $period);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($measurePerf(PerformancePreset::TwelveMonths))->toBe($measurePerf(PerformancePreset::SevenDays));

    // Operational dashboard query count independent of stay volume.
    $measureOps = static function (Property $p, User $u): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(DashboardTiles::class)->forDate($p, CarbonImmutable::parse('2026-06-15'), true, true);
        app(DashboardTodo::class)->forDate($p, CarbonImmutable::parse('2026-06-15'), $u);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $beforeVolume = $measureOps($property, $owner);
    for ($i = 1; $i <= 10; $i++) {
        $room = Room::factory()->for($property)->for($ctx['roomType'])->create(['number' => '5'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-15', '2026-06-17', $room);
    }
    $afterVolume = $measureOps($property, $owner);

    expect($afterVolume)->toBe($beforeVolume);
});
