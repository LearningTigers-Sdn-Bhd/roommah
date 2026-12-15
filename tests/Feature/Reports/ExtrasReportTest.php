<?php

declare(strict_types=1);

use App\Data\Reports\ReportFilters;
use App\Enums\Rates\InclusionEnd;
use App\Enums\Rates\InclusionStart;
use App\Enums\Reports\ReportKey;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Facilities;
use App\Features\Meals;
use App\Features\Transportation;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Rates\RatePlan;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\UnitTransportLeg;
use App\Services\Reports\FacilityBookingsReport;
use App\Services\Reports\MealCountsReport;
use App\Services\Reports\ReportRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\MealsTestHelper;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00'));
});

it('guards the report, export and layout by property, permission and module', function (string $slug): void {
    $p = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($p);
    $url = "/p/$p->code/reports/$slug";
    $this->actingAs($owner)->get($url)->assertNotFound();
    $this->post($url.'/pdf')->assertNotFound();
    $this->post($url.'/spreadsheet')->assertNotFound();
    $this->put($url.'/layout')->assertNotFound();
    Feature::for($p)->activate(Meals::class);
    Feature::for($p)->activate(Facilities::class);
    Feature::for($p)->activate(Transportation::class, ['boat', 'road']);
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('reports/show')->where('report', $slug));
    $this->actingAs(PropertyTestHelper::addStaff($p, DefaultRoleEnum::Housekeeping))->get($url)->assertForbidden();
    $this->actingAs(PropertyTestHelper::addStaff(PropertyTestHelper::createProperty()))->get($url)->assertNotFound();
})->with(['meal-summary', 'boat-manifest', 'transfer-manifest', 'facility-bookings']);

it('counts meals by date, honours selected keys and exports the same rows', function (): void {
    ['property' => $p,'staff' => $owner] = MealsTestHelper::world();
    $plan = RatePlan::factory()->for($p)->create();
    MealsTestHelper::include($plan, MealsTestHelper::period($p, 'Breakfast'), InclusionStart::DayAfterArrival, InclusionEnd::DepartureDay);
    MealsTestHelper::stay($plan, '2026-12-13', '2026-12-15', adults: 2, children: 1);
    $report = app(MealCountsReport::class);
    $filters = new ReportFilters('2026-12-14', '2026-12-15');
    DB::enableQueryLog();
    DB::flushQueryLog();
    $rows = $report->rows($p, $filters);
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($count)->toBeLessThanOrEqual(10);
    expect($report->totals($rows)->figures)->toBe(['adults' => 4, 'children' => 2, 'total' => 6])
        ->and($report->rows($p, $filters, [$rows[0]->key]))->toHaveCount(1);
    $this->actingAs($owner)->post("/p/$p->code/reports/meal-summary/spreadsheet", ['from' => $filters->from, 'to' => $filters->to, 'rowKeys' => [$rows[0]->key], 'format' => 'csv'])->assertOk();
});

it('groups bookings by slot with bounded queries and excludes cancelled quantities', function (): void {
    $p = PropertyTestHelper::createProperty(live: true);
    Feature::for($p)->activate(Facilities::class);
    $facility = Facility::factory()->byPerson()->for($p)->create();
    $data = ['property_id' => $p->id, 'facility_id' => $facility->id];
    FacilityBooking::factory()->count(3)->create($data);
    FacilityBooking::factory()->create([...$data, 'status' => 'cancelled', 'cancelled_at' => now()]);
    $other = FacilityBooking::factory()->create();
    $filters = new ReportFilters('2026-12-15', '2026-12-15');
    $report = app(FacilityBookingsReport::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $rows = $report->rows($p, $filters);
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($count)->toBeLessThanOrEqual(9)->and($rows)->toHaveCount(4)
        ->and($rows[0]->cells()['capacity'])->toBe('3 / 20')
        ->and($report->totals($rows)->figures['total'])->toBe(3)
        ->and($report->rows($p, $filters, [$other->id]))->toBe([]);
    $this->actingAs(PropertyTestHelper::addStaff($p))->post("/p/$p->code/reports/facility-bookings/pdf", ['from' => $filters->from, 'to' => $filters->to])->assertOk();
});

it('uses the same boat and road legs as the boards and respects mode switches', function (): void {
    ['property' => $p,'staff' => $owner,'unit' => $unit] = TransportationTestHelper::world();
    $departure = TransportDeparture::factory()->for($p)->create();
    UnitTransportLeg::factory()->scheduled($departure)->create(['reservation_unit_id' => $unit->id]);
    UnitTransportLeg::factory()->create(['reservation_unit_id' => $unit->id]);
    $this->actingAs($owner);
    foreach (['boat-manifest', 'transfer-manifest'] as $slug) {
        $report = app(ReportRegistry::class)->definition(ReportKey::from($slug));
        $filters = new ReportFilters('2026-10-14', '2026-10-14');
        DB::enableQueryLog();
        DB::flushQueryLog();
        $rows = $report->rows($p, $filters);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($count)->toBeLessThanOrEqual(30)
            ->and($report->rows($p, $filters, ['unknown']))->toBe([])
            ->and($rows[0]->cells())->not->toHaveKeys(['phone', 'leadGuest']);
        $this->get("/p/$p->code/reports/$slug?date=2026-10-14")->assertOk()->assertInertia(fn ($page) => $page->where('pagination.total', 1)->where('rows.0.cells.total', '2'));
    }
    Feature::for($p)->activate(Transportation::class, ['road']);
    $this->get("/p/$p->code/reports/boat-manifest")->assertNotFound();
    $this->get("/p/$p->code/reports/transfer-manifest")->assertOk();
});
