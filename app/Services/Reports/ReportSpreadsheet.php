<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\SpreadsheetFormat;
use App\Support\SpreadsheetCell;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Writes the visible columns of a report to a CSV or XLSX file, one row at a time so a long report never builds the
 * whole file in memory. Every text cell goes through `SpreadsheetCell`, so a value such as `=HYPERLINK(...)` is
 * exported as literal text (SEC-04); numbers stay numbers. A temporary XLSX file is deleted after the send, and on any
 * failure while writing it.
 */
final class ReportSpreadsheet
{
    /**
     * @param  list<ReportRow>  $rows
     */
    public function download(ReportLayoutData $layout, array $rows, SpreadsheetFormat $format, ?ReportTotals $totals, ?string $currency, string $filename): StreamedResponse|BinaryFileResponse
    {
        return $format === SpreadsheetFormat::Csv
            ? $this->csv($layout, $rows, $totals, $currency, $filename)
            : $this->xlsx($layout, $rows, $totals, $currency, $filename);
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    private function csv(ReportLayoutData $layout, array $rows, ?ReportTotals $totals, ?string $currency, string $filename): StreamedResponse
    {
        $columns = $layout->visibleColumns();
        $header = array_map(static fn (ReportLayoutColumnData $column): string => SpreadsheetCell::safe($column->heading($currency)), $columns);

        return response()->streamDownload(function () use ($columns, $header, $rows, $totals): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, $header, escape: '');

            foreach ($rows as $row) {
                $values = $row->values();
                fputcsv($out, array_map(
                    static fn (ReportLayoutColumnData $column): int|float|string => self::csvCell($values[$column->key] ?? ''),
                    $columns,
                ), escape: '');
            }

            if ($totals !== null) {
                $values = $totals->valuesFor($columns);
                fputcsv($out, array_map(
                    static fn (ReportLayoutColumnData $column): int|float|string => self::csvCell($values[$column->key] ?? ''),
                    $columns,
                ), escape: '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => SpreadsheetFormat::Csv->mimeType()]);
    }

    /**
     * A CSV cell: text is made safe, a count stays whole and money keeps two decimals, so the file reconciles with the
     * screen to the sen. A spreadsheet still reads a two-decimal amount as a number.
     */
    private static function csvCell(int|float|string $value): int|float|string
    {
        return match (true) {
            is_float($value) => number_format($value, 2, '.', ''),
            default => SpreadsheetCell::value($value),
        };
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    private function xlsx(ReportLayoutData $layout, array $rows, ?ReportTotals $totals, ?string $currency, string $filename): BinaryFileResponse
    {
        $columns = $layout->visibleColumns();
        $path = tempnam(sys_get_temp_dir(), 'rm-report-');

        if ($path === false) {
            throw new \RuntimeException('The export file could not be created.');
        }

        $target = $path.'.xlsx';

        if (! rename($path, $target)) {
            @unlink($path);

            throw new \RuntimeException('The export file could not be created.');
        }

        try {
            $writer = SimpleExcelWriter::create($target, 'xlsx');
            $writer->addRow(array_map(static fn (ReportLayoutColumnData $column): string => SpreadsheetCell::safe($column->heading($currency)), $columns));

            foreach ($rows as $row) {
                $values = $row->values();
                $writer->addRow(array_map(
                    static fn (ReportLayoutColumnData $column): int|float|string => SpreadsheetCell::value($values[$column->key] ?? ''),
                    $columns,
                ));
            }

            if ($totals !== null) {
                $values = $totals->valuesFor($columns);
                $writer->addRow(array_map(
                    static fn (ReportLayoutColumnData $column): int|float|string => SpreadsheetCell::value($values[$column->key] ?? ''),
                    $columns,
                ));
            }

            $writer->close();
        } catch (Throwable $exception) {
            @unlink($target);

            throw $exception;
        }

        return response()->download($target, $filename, ['Content-Type' => SpreadsheetFormat::Xlsx->mimeType()])
            ->deleteFileAfterSend(true);
    }
}
