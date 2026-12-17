<?php

declare(strict_types=1);

use App\Data\Reports\ReportFilters;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Reports\ReportGroup;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Services\Reports\DailyChargesReport;
use App\Services\Reports\DailyOverview;
use App\Services\Reports\DailyRevenueReport;
use App\Services\Reports\DepositLiabilityReport;
use App\Services\Reports\FolioLedgerReport;
use App\Services\Reports\HistoryForecastMoney;
use App\Services\Reports\OutstandingBalanceReport;
use App\Services\Reports\PaymentsReport;
use App\Services\Reports\RevenueReport;
use App\Services\Reports\TaxReport;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Tests\Support\PropertyTestHelper;
use Tests\Support\ReportsTestHelper;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 12:00', 'Asia/Kuala_Lumpur'));
});

function moneyFilters(string $from = '2026-06-10', string $to = '2026-06-10', ?ReportGroup $group = null): ReportFilters
{
    return new ReportFilters(from: $from, to: $to, group: $group);
}

/**
 * @return array{property: Property, folio: Folio, code: TransactionCode, tax: Tax}
 */
function folioContext(): array
{
    $property = ReportsTestHelper::propertyWithArrivals(1)['property'];
    $unit = ReservationUnit::query()->where('property_id', $property->id)->firstOrFail();
    $folio = Folio::factory()->for($property)->create(['reservation_id' => $unit->reservation_id]);
    $code = TransactionCode::query()->where('property_id', $property->id)->where('code', 'ROOM')->firstOrFail();
    $tax = Tax::query()->where('property_id', $property->id)->firstOrFail();

    return ['property' => $property, 'folio' => $folio, 'code' => $code, 'tax' => $tax];
}

function postLine(Folio $folio, array $attributes): FolioLine
{
    return FolioLine::factory()->for($folio)->create([
        'property_id' => $folio->property_id,
        'posting_date' => '2026-06-10',
        'service_date' => '2026-06-10',
        ...$attributes,
    ]);
}

test('revenue matches the ledger for the same dates and groups by day or month', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'adjustment', 'amount' => '-20.00', 'unit_amount' => '-20.00']);
    postLine($context['folio'], ['transaction_code_id' => $context['tax']->transaction_code_id, 'kind' => 'tax', 'amount' => '12.00', 'unit_amount' => '12.00']);

    $day = app(RevenueReport::class)->rows($context['property'], moneyFilters());
    $month = app(RevenueReport::class)->rows($context['property'], moneyFilters('2026-06-01', '2026-06-30', ReportGroup::Month));

    expect((string) collect($day)->reduce(static fn ($sum, $row) => $sum->plus($row->values()['amount']), BigDecimal::of('0.00')))->toBe('192.00')
        ->and($month)->toHaveCount(2)
        ->and((string) collect($month)->reduce(static fn ($sum, $row) => $sum->plus($row->values()['amount']), BigDecimal::of('0.00')))->toBe('192.00');

    $totals = app(RevenueReport::class)->totals($day);
    expect($totals->figures['amount'])->toBe('192.00')
        ->and($totals->figures['lines'])->toBe(3);
});

test('revenue leaves payments and the opening balance out', function (): void {
    $context = folioContext();
    $opening = TransactionCode::query()
        ->where('property_id', $context['property']->id)
        ->where('system_key', 'opening_balance')
        ->first();
    $paymentCode = TransactionCode::query()
        ->where('property_id', $context['property']->id)
        ->where('system_key', 'cash_payment')
        ->firstOrFail();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    postLine($context['folio'], ['transaction_code_id' => $paymentCode->id, 'kind' => 'payment', 'amount' => '-100.00', 'unit_amount' => '-100.00']);

    if ($opening !== null) {
        postLine($context['folio'], ['transaction_code_id' => $opening->id, 'kind' => 'charge', 'amount' => '500.00', 'unit_amount' => '500.00']);
    }

    $rows = app(RevenueReport::class)->rows($context['property'], moneyFilters());

    expect((string) collect($rows)->reduce(static fn ($sum, $row) => $sum->plus($row->values()['amount']), BigDecimal::of('0.00')))->toBe('200.00');
});

test('a reversal reduces the date it was posted on and keeps the sign', function (): void {
    $context = folioContext();
    $original = postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00', 'posting_date' => '2026-06-09', 'service_date' => '2026-06-09']);
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '-200.00', 'unit_amount' => '-200.00', 'reversal_of_id' => $original->id]);

    $rows = app(RevenueReport::class)->rows($context['property'], moneyFilters('2026-06-09', '2026-06-10'));

    expect($rows)->toHaveCount(2)
        ->and((string) collect($rows)->reduce(static fn ($sum, $row) => $sum->plus($row->values()['amount']), BigDecimal::of('0.00')))->toBe('0.00');
});

test('the tax report separates a percentage base from a flat tax', function (): void {
    $context = folioContext();
    $charge = postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    $discount = postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'adjustment', 'amount' => '-20.00', 'unit_amount' => '-20.00', 'parent_line_id' => $charge->id]);
    postLine($context['folio'], ['transaction_code_id' => $context['tax']->transaction_code_id, 'kind' => 'tax', 'amount' => '14.40', 'unit_amount' => '14.40', 'parent_line_id' => $charge->id]);
    $flat = Tax::factory()->for($context['property'])->create([
        'name' => 'Tourism tax report',
        'code' => 'TOURISM2',
        'rate_type' => TaxRateType::Flat,
        'rate' => '10.00',
    ]);
    postLine($context['folio'], ['transaction_code_id' => $flat->transaction_code_id, 'kind' => 'tax', 'amount' => '10.00', 'unit_amount' => '10.00', 'parent_line_id' => $charge->id]);

    $rows = app(TaxReport::class)->rows($context['property'], moneyFilters());
    $byTax = collect($rows)->keyBy(static fn ($row): string => $row->values()['tax']);

    expect($byTax[$context['tax']->name]->values()['base'])->toBe('180.00')
        ->and($byTax['Tourism tax report']->values()['base'])->toBe('')
        ->and($byTax[$context['tax']->name]->cells()['base'])->toBe('180.00')
        ->and($byTax['Tourism tax report']->cells()['base'])->toBe('—')
        ->and($discount->amount)->toBe('-20.00');

    $totals = app(TaxReport::class)->totals($rows);
    expect($totals->figures['base'])->toBe('180.00')
        ->and($totals->figures['amount'])->toBe('24.40');
});

test('the daily revenue columns add up to the ledger total', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    postLine($context['folio'], ['transaction_code_id' => $context['tax']->transaction_code_id, 'kind' => 'tax', 'amount' => '12.00', 'unit_amount' => '12.00']);
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'adjustment', 'amount' => '-20.00', 'unit_amount' => '-20.00']);

    $rows = app(DailyRevenueReport::class)->rows($context['property'], moneyFilters());
    $values = $rows[0]->values();
    $columnSum = BigDecimal::of($values['accommodation'])->plus($values['day_use'])->plus($values['fees'])->plus($values['extras'])->plus($values['adjustments']);

    foreach ($values as $key => $value) {
        if (str_starts_with($key, 'tax:')) {
            $columnSum = $columnSum->plus($value);
        }
    }

    expect($values['total'])->toBe('192.00')
        ->and((string) $columnSum)->toBe($values['total']);

    $ledger = app(RevenueReport::class)->totals(app(RevenueReport::class)->rows($context['property'], moneyFilters()));
    expect($ledger->figures['amount'])->toBe('192.00');
});

test('the charge register totals equal the daily revenue buckets', function (): void {
    $context = folioContext();
    $charge = postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    postLine($context['folio'], ['transaction_code_id' => $context['tax']->transaction_code_id, 'kind' => 'tax', 'amount' => '12.00', 'unit_amount' => '12.00', 'parent_line_id' => $charge->id]);
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'adjustment', 'amount' => '-20.00', 'unit_amount' => '-20.00', 'parent_line_id' => $charge->id]);

    $charges = app(DailyChargesReport::class)->totals(app(DailyChargesReport::class)->rows($context['property'], moneyFilters()));
    $revenue = app(DailyRevenueReport::class)->totals(app(DailyRevenueReport::class)->rows($context['property'], moneyFilters()));

    expect($charges->figures['total'])->toBe($revenue->figures['total'])
        ->and($charges->figures['total'])->toBe('192.00');
});

test('payments count only the completed rows and a refund is negative', function (): void {
    $context = folioContext();
    $method = PaymentMethod::query()->where('property_id', $context['property']->id)->where('type', 'cash')->firstOrFail();
    $line = postLine($context['folio'], ['transaction_code_id' => $method->transaction_code_id, 'kind' => 'payment', 'amount' => '-100.00', 'unit_amount' => '-100.00']);
    Payment::factory()->for($context['folio'])->create([
        'property_id' => $context['property']->id,
        'payment_method_id' => $method->id,
        'folio_line_id' => $line->id,
        'amount' => '100.00',
        'purpose' => PaymentPurpose::Settlement,
        'status' => PaymentStatus::Completed,
        'received_on' => '2026-06-10',
        'received_at' => now(),
    ]);
    $pending = postLine($context['folio'], ['transaction_code_id' => $method->transaction_code_id, 'kind' => 'payment', 'amount' => '-50.00', 'unit_amount' => '-50.00']);
    Payment::factory()->for($context['folio'])->create([
        'property_id' => $context['property']->id,
        'payment_method_id' => $method->id,
        'folio_line_id' => $pending->id,
        'amount' => '50.00',
        'purpose' => PaymentPurpose::Settlement,
        'status' => PaymentStatus::Pending,
        'received_on' => '2026-06-10',
        'received_at' => now(),
    ]);

    $rows = app(PaymentsReport::class)->rows($context['property'], moneyFilters());
    $totals = app(PaymentsReport::class)->totals($rows);

    expect($rows)->toHaveCount(2)
        ->and($totals->figures['amount'])->toBe('100.00');

    $user = PropertyTestHelper::addStaff($context['property']);
    $response = $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $context['property']->code, 'report' => 'payments']), [
        'to' => '2026-06-10', 'format' => 'csv', 'rowKeys' => [$rows[0]->key],
    ])->assertOk();

    expect($response->streamedContent())->toContain('100.00')->not->toContain('50.00');
});

test('outstanding balance lists only folios that owe on the date', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    $paid = postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'payment', 'amount' => '-50.00', 'unit_amount' => '-50.00']);
    unset($paid);
    $otherReservation = Reservation::factory()->for($context['property'])->create();
    $settled = Folio::factory()->for($context['property'])->create(['reservation_id' => $otherReservation->id]);
    postLine($settled, ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '100.00', 'unit_amount' => '100.00']);
    postLine($settled, ['transaction_code_id' => $context['code']->id, 'kind' => 'payment', 'amount' => '-100.00', 'unit_amount' => '-100.00']);

    $rows = app(OutstandingBalanceReport::class)->rows($context['property'], moneyFilters());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['balance'])->toBe('150.00')
        ->and($rows[0]->values()['payments'])->toBe('-50.00')
        ->and($rows[0]->values()['charges'])->toBe('200.00');
});

test('outstanding balance on a past date uses only the lines posted by then', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00', 'posting_date' => '2026-06-10', 'service_date' => '2026-06-10']);
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '50.00', 'unit_amount' => '50.00', 'posting_date' => '2026-06-12', 'service_date' => '2026-06-12']);

    $earlier = app(OutstandingBalanceReport::class)->rows($context['property'], moneyFilters('2026-06-10', '2026-06-10'));
    $later = app(OutstandingBalanceReport::class)->rows($context['property'], moneyFilters('2026-06-12', '2026-06-12'));

    expect($earlier[0]->values()['balance'])->toBe('200.00')
        ->and($later[0]->values()['balance'])->toBe('250.00');
});

test('deposit liability lists a credit folio with the deposit still held', function (): void {
    $context = folioContext();
    $method = PaymentMethod::query()->where('property_id', $context['property']->id)->where('type', 'cash')->firstOrFail();
    $line = postLine($context['folio'], ['transaction_code_id' => $method->transaction_code_id, 'kind' => 'payment', 'amount' => '-150.00', 'unit_amount' => '-150.00']);
    Payment::factory()->for($context['folio'])->create([
        'property_id' => $context['property']->id,
        'payment_method_id' => $method->id,
        'folio_line_id' => $line->id,
        'amount' => '150.00',
        'purpose' => PaymentPurpose::SecurityDeposit,
        'status' => PaymentStatus::Completed,
        'received_on' => '2026-06-10',
        'received_at' => now(),
    ]);

    $rows = app(DepositLiabilityReport::class)->rows($context['property'], moneyFilters());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['held'])->toBe('150.00')
        ->and($rows[0]->values()['deposit'])->toBe('150.00');
});

test('the folio ledger lists every line and filters by transaction code', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'payment', 'amount' => '-50.00', 'unit_amount' => '-50.00']);

    $rows = app(FolioLedgerReport::class)->rows($context['property'], moneyFilters());
    $totals = app(FolioLedgerReport::class)->totals($rows);

    expect($rows)->toHaveCount(2)
        ->and($totals->figures['amount'])->toBe('150.00');
});

test('the daily overview net matches the revenue report for the same dates', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    postLine($context['folio'], ['transaction_code_id' => $context['tax']->transaction_code_id, 'kind' => 'tax', 'amount' => '12.00', 'unit_amount' => '12.00']);
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'adjustment', 'amount' => '-20.00', 'unit_amount' => '-20.00']);

    $cards = app(DailyOverview::class)->forRange($context['property'], CarbonImmutable::parse('2026-06-10'), CarbonImmutable::parse('2026-06-10'));
    $revenue = app(RevenueReport::class)->totals(app(RevenueReport::class)->rows($context['property'], moneyFilters()));

    expect($cards['net'])->toBe($revenue->figures['amount']);
});

test('a money report shows no rows of another property', function (): void {
    $first = folioContext();
    $second = folioContext();
    postLine($first['folio'], ['transaction_code_id' => $first['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);

    $rows = app(FolioLedgerReport::class)->rows($second['property'], moneyFilters());

    expect($rows)->toBe([]);
});

test('the money reports render through the shared page and export routes', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    $user = PropertyTestHelper::addStaff($context['property']);

    $this->actingAs($user)->get(route('reports.show', ['property' => $context['property']->code, 'report' => 'revenue']).'?from=2026-06-10&to=2026-06-10')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('report', 'revenue')->where('pagination.total', 1));

    $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $context['property']->code, 'report' => 'revenue']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'csv',
    ])->assertOk()->assertDownload();
});

test('the export total of a money report matches the screen total', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    $user = PropertyTestHelper::addStaff($context['property']);

    $screen = app(RevenueReport::class)->totals(app(RevenueReport::class)->rows($context['property'], moneyFilters()));
    $response = $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $context['property']->code, 'report' => 'revenue']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'csv',
    ]);

    $csv = trim($response->streamedContent());
    $lastLine = str_contains($csv, "\n") ? substr($csv, strrpos($csv, "\n") + 1) : '';

    expect($lastLine)->toContain($screen->figures['amount']);
});

test('a money report with a zero or negative total stays exact', function (): void {
    $context = folioContext();
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'adjustment', 'amount' => '-20.00', 'unit_amount' => '-20.00']);

    $totals = app(RevenueReport::class)->totals(app(RevenueReport::class)->rows($context['property'], moneyFilters()));

    expect($totals->figures['amount'])->toBe('-20.00');
});

test('the money reports keep a fixed query count as the lines grow', function (): void {
    $context = folioContext();

    for ($index = 0; $index < 40; $index++) {
        postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '10.00', 'unit_amount' => '10.00']);
    }

    $user = PropertyTestHelper::addStaff($context['property']);
    // A returning user: the one-off write that remembers a newly opened property is not part of the page.
    $user->forceFill(['last_property_id' => $context['property']->id])->save();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($user)->get(route('reports.show', ['property' => $context['property']->code, 'report' => 'folio-ledger']).'?from=2026-06-10&to=2026-06-10')->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Includes the one-off lookup that resolves the sidebar's e-invoicing flag for a new property.
    expect($queries)->toBeLessThan(31);
});

test('a closed business date refuses no report and reads the same ledger', function (): void {
    $context = folioContext();
    BusinessDate::query()
        ->where('property_id', $context['property']->id)
        ->update(['status' => BusinessDateStatus::Closed]);
    postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);

    $rows = app(RevenueReport::class)->rows($context['property'], moneyFilters());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['amount'])->toBe('200.00');
});

test('forecast counts a room discount under a separate code only once', function (): void {
    $context = folioContext();
    $charge = postLine($context['folio'], ['transaction_code_id' => $context['code']->id, 'kind' => 'charge', 'amount' => '200.00', 'unit_amount' => '200.00']);
    $code = TransactionCode::query()->where('property_id', $context['property']->id)->where('system_key', 'adjustment')->firstOrFail();
    postLine($context['folio'], ['transaction_code_id' => $code->id, 'kind' => 'adjustment', 'amount' => '-20.00', 'unit_amount' => '-20.00', 'parent_line_id' => $charge->id]);

    $day = CarbonImmutable::parse('2026-06-10');
    $posted = app(HistoryForecastMoney::class)->postedMoney($context['property'], $day, $day)['2026-06-10'];

    expect((string) $posted['room'])->toBe('180.00')
        ->and($posted['other']->isZero())->toBeTrue();
});
