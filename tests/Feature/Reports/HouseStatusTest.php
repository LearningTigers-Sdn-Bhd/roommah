<?php

declare(strict_types=1);

use App\Data\Reports\HouseStatusRow;
use App\Data\Reports\ReportFilters;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Models\Catalogues\ChargeItem;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Reservations\UnitAddOn;
use App\Models\Rooms\RoomBlock;
use App\Services\Reports\HouseStatusReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;
use Tests\Support\ReportsTestHelper;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 12:00', 'Asia/Kuala_Lumpur'));
});

/** @return list<HouseStatusRow> */
function houseStatus(array $context): array
{
    return app(HouseStatusReport::class)->rows($context['property'], new ReportFilters(from: '2026-06-10', to: '2026-06-10'));
}

test('a tile carries the print label, the cleaning times in property time and whether the room left', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $context['room101']->update(['print_label' => '1KING+TWIN']);
    $unit = FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-08', '2026-06-10', $context['room101'], status: UnitStatus::CheckedIn);
    $unit['unit']->forceFill(['status' => UnitStatus::CheckedOut, 'checked_out_at' => now()])->save();
    RoomCleaning::factory()->create([
        'property_id' => $context['property']->id,
        'room_id' => $context['room101']->id,
        'date' => '2026-06-10',
        'started_at' => CarbonImmutable::parse('2026-06-10 02:05', 'UTC'),
        'finished_at' => CarbonImmutable::parse('2026-06-10 02:40', 'UTC'),
    ]);

    [$row] = houseStatus($context);

    expect($row->kind)->toBe('out')
        ->and($row->label)->toBe('1KING+TWIN')
        ->and($row->checkedOut)->toBeTrue()
        ->and($row->cleaning?->inTime)->toBe('10:05')
        ->and($row->cleaning?->outTime)->toBe('10:40')
        ->and($row->cleaning?->outDate)->toBe('2026-06-10');
});

test('house status warns about current room flags without carrying them into tomorrow', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $context['room101']->status()->update([
        'do_not_disturb_on' => '2026-06-10', 'is_priority' => true, 'needs_maintenance' => true,
    ]);
    FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-09', '2026-06-12', $context['room101'], status: UnitStatus::CheckedIn);

    $next = app(HouseStatusReport::class)->rows($context['property'], new ReportFilters(from: '2026-06-11', to: '2026-06-11'));
    expect(houseStatus($context)[0]->warnings)->toBe(['dnd', 'priority', 'maintenance'])
        ->and($next[0]->warnings)->toBe([]);
});

test('selected CSV exports carry the room warnings and exclude other rooms', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $context['property'];
    $context['room101']->status()->update(['do_not_disturb_on' => '2026-06-10']);
    $context['room102']->status()->update(['remark' => 'Outside selection']);
    foreach (['room101', 'room102'] as $key) {
        FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-09', '2026-06-12', $context[$key], status: UnitStatus::CheckedIn);
    }

    $rows = houseStatus($context);
    expect($rows)->toHaveCount(2);
    $response = $this->actingAs(PropertyTestHelper::addStaff($property))->post(route('reports.spreadsheet', [
        'property' => $property->code, 'report' => 'house-status',
    ]), ['date' => '2026-06-10', 'format' => 'csv', 'rowKeys' => [$rows[0]->key]]);

    $response->assertOk();
    expect($response->streamedContent())->toContain('Do not disturb')->not->toContain('Outside selection');
});

test('management uses the room remark when the block has no notes', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $context['room101']->status()->update(['remark' => 'Replace towels']);
    RoomBlock::factory()->for($context['property'])->for($context['room101'])->create([
        'reason' => RoomBlockReason::OwnerUse,
        'starts_on' => '2026-06-10',
        'ends_on' => '2026-06-10',
        'notes' => null,
    ]);

    expect(houseStatus($context)[0]->remark)->toBe('Replace towels');
});

test('a selected house status PDF only lists setup items for included stays', function (): void {
    ['property' => $property, 'units' => $units] = ReportsTestHelper::propertyWithArrivals(2, '2026-06-10');
    $bed = ChargeItem::factory()->create(['property_id' => $property->id, 'housekeeping_item' => true, 'charging_unit' => ChargingUnit::PerStay]);
    foreach ($units as $unit) {
        UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id, 'charge_item_id' => $bed->id, 'quantity' => 1, 'service_date' => null]);
    }

    $report = app(HouseStatusReport::class);
    $filters = new ReportFilters(from: '2026-06-10', to: '2026-06-10');
    $rows = $report->rows($property, $filters, ['unit:'.$units[1]->id]);
    $items = $report->printData($property, $filters, $rows)['items'];

    expect(array_column($items, 'key'))->toBe([$units[1]->id.':'.$bed->id]);
});

test('the label falls back to the initials of the room type', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $context['roomType']->update(['name' => 'Deluxe Super King Room']);
    FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-10', '2026-06-11', $context['room101']);

    [$row] = houseStatus($context);

    expect($row->label)->toBe('DSK')->and($row->group)->toStartWith('In · ');
});

test('the layout preview uses the same grid as the printed house status', function (): void {
    $property = FrontDeskTestHelper::setupProperty('2026-06-10')['property'];
    $grid = false;
    View::composer('pdf.house-status', function () use (&$grid): void {
        $grid = true;
    });

    $this->actingAs(PropertyTestHelper::addStaff($property))->post(route('reports.layout.preview', [
        'property' => $property->code, 'report' => 'house-status',
    ]), [
        'date' => '2026-06-10',
        'orientation' => 'landscape',
        'columns' => array_map(
            static fn (string $key): array => ['key' => $key, 'visible' => true],
            array_column(app(HouseStatusReport::class)->columns($property), 'key'),
        ),
    ])->assertOk()->assertHeader('content-type', 'application/pdf');

    expect($grid)->toBeTrue();
});

test('the page renders the tile board and the PDF renders the grid', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    FrontDeskTestHelper::createOvernightUnit($context['property'], $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-09', '2026-06-12', $context['room101'], status: UnitStatus::CheckedIn);
    $args = ['property' => $context['property']->code, 'report' => 'house-status'];
    $viewer = PropertyTestHelper::addStaff($context['property']);

    $this->actingAs($viewer)->get(route('reports.show', $args))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('reports/house-status')->has('tiles', 1)->where('isToday', true));

    $this->actingAs($viewer)->post(route('reports.pdf', $args), ['date' => '2026-06-10'])
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});
