<?php

declare(strict_types=1);

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportRow;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\SpreadsheetFormat;
use App\Services\Reports\FolioLedgerReport;
use App\Services\Reports\Money;
use App\Services\Reports\ReportSpreadsheet;
use App\Services\Reports\RevenueChart;
use App\Services\Reports\SpreadsheetRows;
use App\Support\SpreadsheetCell;
use Tests\Support\PropertyTestHelper;
use Tests\Support\ReportsTestHelper;

function frameworkLayout(): ReportLayoutData
{
    return new ReportLayoutData(PageOrientation::Portrait, [
        ReportLayoutColumnData::fromColumn(new ReportColumn('name', 'Name', ColumnAlign::Left), true),
        ReportLayoutColumnData::fromColumn(new ReportColumn('amount', 'Amount', ColumnAlign::Right, money: true), true),
    ]);
}

test('a spreadsheet write that fails leaves no temporary file behind', function (): void {
    $before = glob(sys_get_temp_dir().'/rm-report-*') ?: [];
    $spreadsheet = app(ReportSpreadsheet::class);

    $failingRow = new class implements ReportRow
    {
        public int|string $key = 'row';

        public function cells(): array
        {
            return ['name' => 'x', 'amount' => '0.00'];
        }

        public function values(): array
        {
            throw new RuntimeException('The row cannot be written.');
        }
    };

    expect(fn () => $spreadsheet->download(frameworkLayout(), [$failingRow], SpreadsheetFormat::Xlsx, null, null, 'boom.xlsx'))
        ->toThrow(RuntimeException::class, 'The row cannot be written.');

    expect(glob(sys_get_temp_dir().'/rm-report-*') ?: [])->toBe($before);
});

test('a long CSV export streams without building the file in memory', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(60)['property'];
    $user = PropertyTestHelper::addStaff($property);
    $baseline = memory_get_usage();

    $response = $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $property->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'csv',
    ]);

    $response->assertOk();
    $bytes = strlen($response->streamedContent());

    expect(substr_count($response->streamedContent(), "\n"))->toBe(62)
        ->and($bytes)->toBeGreaterThan(1000)
        ->and(memory_get_peak_usage() - $baseline)->toBeLessThan(64 * 1024 * 1024);
});

test('all export paths neutralise spreadsheet prefixes without altering signed amounts', function (): void {
    foreach (['=', '+', '-', '@', "\t", "\r"] as $prefix) {
        foreach (['', '   '] as $spaces) {
            $text = $spaces.$prefix.'SUM(A1:A2)';
            expect(SpreadsheetCell::safe($text))->toBe("'".$text);
        }
    }

    expect(SpreadsheetCell::safe('-162.05'))->toBe('-162.05');
});

test('report rows and charts preserve the last cent across large offsetting amounts', function (): void {
    $rows = [];
    foreach (['999999999999999.99', '-999999999999999.98'] as $index => $amount) {
        $rows[] = new ArrayReportRow($index, [], ['code' => 'AAA', 'period' => '2026-06-01', 'amount' => $amount]);
    }
    $chart = (new RevenueChart)->make($rows);

    expect($chart['periods'][0]['value'])->toBe('0.01')
        ->and($chart['codes'][0]['value'])->toBe('0.01')
        ->and(Money::display('999999999999999.99'))->toBe('999999999999999.99');
});

test('a spreadsheet larger than the memory buffer sorts and totals the same rows twice', function (): void {
    $source = static function (): Generator {
        for ($id = 1; $id <= 600; $id++) {
            yield new ArrayReportRow($id, [], ['name' => str_repeat('x', 4096), 'amount' => $id.'.01']);
        }
    };

    $rows = new SpreadsheetRows($source(), '-amount');
    $totals = app(FolioLedgerReport::class)->totals($rows);
    $csv = app(ReportSpreadsheet::class)->download(frameworkLayout(), $rows, SpreadsheetFormat::Csv, $totals, null, 'sorted.csv');

    ob_start();
    $csv->sendContent();
    $lines = explode("\n", trim((string) ob_get_clean()));

    expect($rows)->toHaveCount(600)
        ->and($lines)->toHaveCount(602)
        ->and($lines[1])->toEndWith(',600.01')
        ->and($lines[600])->toEndWith(',1.01')
        ->and($lines[601])->toEndWith(',180306.00');
});
