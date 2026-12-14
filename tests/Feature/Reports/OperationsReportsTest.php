<?php

declare(strict_types=1);

use App\Data\Reports\ReportFilters;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditException;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\User;
use App\Services\Reports\CashUpReport;
use App\Services\Reports\HousekeepingItemsReport;
use App\Services\Reports\HousekeepingLogReport;
use App\Services\Reports\NightAuditHistoryReport;
use App\Services\Reports\OccupancyByRoomTypeReport;
use App\Services\Reports\PaymentsReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;
use Tests\Support\ReportsTestHelper;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-11 12:00', 'Asia/Kuala_Lumpur'));
});

function operationsFilters(string $from, ?string $to = null): ReportFilters
{
    return new ReportFilters(from: $from, to: $to ?? $from);
}

/**
 * Close `$date` the way the night audit does: the current date moves to `$date` as Auditing, the snapshots are written,
 * then it closes and the old current date opens again.
 */
function closedDate(Property $property, string $date, ?Closure $snapshots = null): BusinessDate
{
    $current = BusinessDate::query()->where('property_id', $property->id)->current()->firstOrFail();
    $openDate = $current->date->toDateString();
    $current->forceFill(['date' => $date, 'status' => BusinessDateStatus::Auditing])->save();

    if ($snapshots !== null) {
        $snapshots();
    }

    $current->forceFill(['status' => BusinessDateStatus::Closed, 'closed_at' => now()])->save();
    BusinessDate::factory()->for($property)->create(['date' => $openDate, 'status' => BusinessDateStatus::Open, 'opened_at' => now()]);

    return $current;
}

function roomRevenue(Property $property, string $date, string $amount): void
{
    $unit = ReservationUnit::factory()->create(['property_id' => $property->id]);
    $folio = Folio::factory()->for($property)->create(['reservation_id' => $unit->reservation_id]);
    FolioLine::factory()->for($folio)->create([
        'property_id' => $property->id,
        'transaction_code_id' => TransactionCode::query()->where('property_id', $property->id)->where('code', 'ROOM')->value('id'),
        'kind' => 'charge',
        'amount' => $amount,
        'unit_amount' => $amount,
        'posting_date' => $date,
        'service_date' => $date,
    ]);
}

test('night audit history shows each run with its exceptions, occupancy and revenue', function (): void {
    $property = FrontDeskTestHelper::setupProperty('2026-06-11')['property'];
    $date = closedDate($property, '2026-06-10', static function () use ($property): void {
        DB::table('daily_statistics')->insert([
            'property_id' => $property->id, 'business_date' => '2026-06-10',
            'rooms_available' => 2, 'rooms_sold' => 1, 'beds_available' => 0, 'beds_sold' => 0,
            'complimentary_sold' => 0, 'arrivals' => 0, 'departures' => 0, 'no_shows' => 0,
            'in_house_guests' => 0, 'in_house_adults' => 0, 'in_house_children' => 0, 'day_use_sold' => 0,
            'occupancy' => 50, 'room_revenue' => 200, 'adr' => 200, 'revpar' => 100, 'day_use_revenue' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    });
    $audit = NightAudit::factory()->create(['property_id' => $property->id, 'business_date_id' => $date->id, 'status' => AuditStatus::Completed]);
    NightAuditException::factory()->create(['night_audit_id' => $audit->id]);
    NightAuditException::factory()->resolved()->create(['night_audit_id' => $audit->id]);
    roomRevenue($property, '2026-06-10', '200.00');
    $other = FrontDeskTestHelper::setupProperty('2026-06-11')['property'];
    NightAudit::factory()->create(['property_id' => $other->id, 'business_date_id' => closedDate($other, '2026-06-10')->id, 'status' => AuditStatus::Completed]);

    $report = app(NightAuditHistoryReport::class);
    $rows = $report->rows($property, operationsFilters('2026-06-01', '2026-06-11'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values())->toMatchArray([
            'date' => '2026-06-10', 'exceptions_open' => 1, 'exceptions_total' => 2, 'occupancy' => '50.00', 'revenue' => '200.00',
        ])
        ->and($report->totals($rows)->figures['exceptions_total'])->toBe(2);
});

test('night audit history hides the figures of a run that did not complete', function (): void {
    $property = FrontDeskTestHelper::setupProperty('2026-06-10')['property'];
    $date = BusinessDate::query()->where('property_id', $property->id)->current()->firstOrFail();
    $date->forceFill(['status' => BusinessDateStatus::Auditing])->save();
    NightAudit::factory()->create(['property_id' => $property->id, 'business_date_id' => $date->id, 'status' => AuditStatus::Failed]);
    roomRevenue($property, '2026-06-10', '200.00');

    $rows = app(NightAuditHistoryReport::class)->rows($property, operationsFilters('2026-06-10'));

    expect($rows[0]->values()['occupancy'])->toBe('')
        ->and($rows[0]->values()['revenue'])->toBe('');
});

test('occupancy by room type adds the closed snapshot to the live open date', function (): void {
    $context = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $context['property'];
    closedDate($property, '2026-06-10', static fn () => DB::table('daily_room_type_statistics')->insert([
        'property_id' => $property->id, 'business_date' => '2026-06-10', 'room_type_id' => $context['roomType']->id,
        'available' => 2, 'sold' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]));
    FrontDeskTestHelper::createOvernightUnit($property, $context['roomType'], $context['ratePlan'], $context['source'], '2026-06-11', '2026-06-13', $context['room101'], status: UnitStatus::CheckedIn);

    $report = app(OccupancyByRoomTypeReport::class);
    $rows = $report->rows($property, operationsFilters('2026-06-10', '2026-06-20'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values())->toMatchArray(['room_type' => 'Deluxe', 'available' => 4, 'sold' => 2, 'occupancy' => '50.00'])
        ->and($report->totals($rows)->figures['occupancy'])->toBe('50.00');
});

test('the housekeeping log lists each cleaning of the property with its minutes', function (): void {
    $context = ReportsTestHelper::propertyWithRoom();
    $housekeeper = User::factory()->create(['name' => 'Siti']);
    RoomCleaning::factory()->create([
        'property_id' => $context['property']->id, 'room_id' => $context['room']->id, 'date' => '2026-06-10',
        'housekeeper_id' => $housekeeper->id, 'started_at' => '2026-06-10 02:00:00', 'finished_at' => '2026-06-10 02:30:00',
    ]);
    RoomCleaning::factory()->create(['date' => '2026-06-10']);

    $report = app(HousekeepingLogReport::class);
    $rows = $report->rows($context['property'], operationsFilters('2026-06-10'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values())->toMatchArray(['room' => '101', 'housekeeper' => 'Siti', 'in' => '10:00', 'out' => '10:30', 'minutes' => 30])
        ->and($report->totals($rows)->figures['minutes'])->toBe(30);
});

test('a housekeeping log export refuses a row key that is not an id', function (): void {
    $property = ReportsTestHelper::propertyWithRoom()['property'];
    $user = PropertyTestHelper::addStaff($property);

    $this->actingAs($user)->postJson(route('reports.spreadsheet', ['property' => $property->code, 'report' => 'housekeeping-log']), [
        'from' => '2026-06-10', 'format' => 'csv', 'rowKeys' => ['99999999999999999999'],
    ])->assertUnprocessable()->assertJsonValidationErrors('rowKeys.0');
});

test('housekeeping items are set up on the first night, stay in the room and are removed after the last', function (): void {
    ['property' => $property, 'units' => [$unit]] = ReportsTestHelper::propertyWithArrivals(1, '2026-06-10');
    $bed = ChargeItem::factory()->create(['property_id' => $property->id, 'name' => 'Extra bed', 'housekeeping_item' => true, 'charging_unit' => ChargingUnit::PerStay]);
    $hidden = ChargeItem::factory()->create(['property_id' => $property->id, 'housekeeping_item' => false]);
    UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id, 'charge_item_id' => $bed->id, 'quantity' => 1, 'service_date' => null]);
    UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id, 'charge_item_id' => $hidden->id]);
    $report = app(HousekeepingItemsReport::class);

    $action = static fn (string $date): array => array_map(
        static fn ($row): string => (string) $row->values()['action'],
        $report->rows($property, operationsFilters($date)),
    );

    expect($action('2026-06-10'))->toBe(['Set up'])
        ->and($action('2026-06-11'))->toBe(['In room'])
        ->and($action('2026-06-12'))->toBe(['Remove'])
        ->and($action('2026-06-13'))->toBe([])
        ->and($report->rows($property, operationsFilters('2026-06-10'))[0]->values()['room'])->toBe('101');
});

test('the cash-up nets payments and refunds by staff and method and matches the payments total', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(1)['property'];
    $unit = ReservationUnit::query()->where('property_id', $property->id)->firstOrFail();
    $folio = Folio::factory()->for($property)->create(['reservation_id' => $unit->reservation_id]);
    $method = PaymentMethod::query()->where('property_id', $property->id)->where('type', 'cash')->firstOrFail();
    $staff = User::factory()->create(['name' => 'Amir']);
    $pay = static function (string $amount, PaymentStatus $status = PaymentStatus::Completed, ?int $refundOf = null) use ($folio, $method, $property, $staff): Payment {
        $signed = $refundOf === null ? '-'.$amount : $amount;
        $line = FolioLine::factory()->for($folio)->create([
            'property_id' => $property->id, 'transaction_code_id' => $method->transaction_code_id, 'kind' => 'payment',
            'amount' => $signed, 'unit_amount' => $signed, 'posting_date' => '2026-06-10', 'service_date' => '2026-06-10',
        ]);

        return Payment::factory()->for($folio)->create([
            'property_id' => $property->id, 'payment_method_id' => $method->id, 'folio_line_id' => $line->id,
            'amount' => $amount, 'purpose' => PaymentPurpose::Settlement, 'status' => $status, 'refund_of_id' => $refundOf,
            ...($refundOf === null ? [] : ['receipt_number' => null]),
            'received_on' => '2026-06-10', 'received_at' => now(), 'received_by' => $staff->id,
        ]);
    };
    $paid = $pay('100.00');
    $pay('30.00', refundOf: $paid->id);
    $pay('50.00', PaymentStatus::Pending);

    $report = app(CashUpReport::class);
    $rows = $report->rows($property, operationsFilters('2026-06-10'));
    $payments = app(PaymentsReport::class);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values())->toMatchArray(['staff' => 'Amir', 'count' => 2, 'in' => '100.00', 'out' => '30.00', 'net' => '70.00'])
        ->and($report->totals($rows)->figures['net'])->toBe($payments->totals($payments->rows($property, operationsFilters('2026-06-10')))->figures['amount'])
        ->and($report->rows(FrontDeskTestHelper::setupProperty('2026-06-10')['property'], operationsFilters('2026-06-10')))->toBe([]);
});

test('every new report page opens for staff with reports.view and stays closed to another property', function (string $slug): void {
    $property = ReportsTestHelper::propertyWithRoom('2026-06-11')['property'];
    $owner = PropertyTestHelper::addStaff($property);
    $stranger = PropertyTestHelper::addStaff(ReportsTestHelper::propertyWithRoom('2026-06-11')['property']);

    $this->actingAs($owner)->get(route('reports.show', ['property' => $property->code, 'report' => $slug]))->assertOk();
    $this->actingAs($stranger)->get(route('reports.show', ['property' => $property->code, 'report' => $slug]))->assertNotFound();
})->with(['night-audit-history', 'occupancy-by-room-type', 'housekeeping-items', 'housekeeping-log', 'cash-up']);
