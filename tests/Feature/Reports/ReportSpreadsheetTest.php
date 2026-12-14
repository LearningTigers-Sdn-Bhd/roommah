<?php

declare(strict_types=1);

use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportRow;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\SpreadsheetFormat;
use App\Services\Reports\ReportSpreadsheet;
use Tests\Support\PropertyTestHelper;
use Tests\Support\ReportsTestHelper;

beforeEach(function (): void {
    foreach (glob(sys_get_temp_dir().'/rm-report-*') ?: [] as $leftover) {
        @unlink($leftover);
    }
});

function frameworkLayout(): ReportLayoutData
{
    return new ReportLayoutData(PageOrientation::Portrait, [
        ReportLayoutColumnData::fromColumn(new ReportColumn('name', 'Name', ColumnAlign::Left), true),
        ReportLayoutColumnData::fromColumn(new ReportColumn('amount', 'Amount', ColumnAlign::Right, money: true), true),
    ]);
}

test('a spreadsheet write that fails leaves no temporary file behind', function (): void {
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

    expect(glob(sys_get_temp_dir().'/rm-report-*') ?: [])->toBe([]);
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
