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
     * @param  iterable<ReportRow>  $rows
     */
    public function download(ReportLayoutData $layout, iterable $rows, SpreadsheetFormat $format, ?ReportTotals $totals, ?string $currency, string $filename): StreamedResponse|BinaryFileResponse
    {
        return $format === SpreadsheetFormat::Csv
            ? $this->csv($layout, $rows, $totals, $currency, $filename)
            : $this->xlsx($layout, $rows, $totals, $currency, $filename);
    }

    /**
     * @param  iterable<ReportRow>  $rows
     */
    private function csv(ReportLayoutData $layout, iterable $rows, ?ReportTotals $totals, ?string $currency, string $filename): StreamedResponse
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
     * @param  iterable<ReportRow>  $rows
     */
    private function xlsx(ReportLayoutData $layout, iterable $rows, ?ReportTotals $totals, ?string $currency, string $filename): BinaryFileResponse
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
                    static fn (ReportLayoutColumnData $column): int|float|string => self::xlsxCell($column, $values[$column->key] ?? ''),
                    $columns,
                ));
            }

            if ($totals !== null) {
                $values = $totals->valuesFor($columns);
                $writer->addRow(array_map(
                    static fn (ReportLayoutColumnData $column): int|float|string => self::xlsxCell($column, $values[$column->key] ?? ''),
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

    /** Only the XLSX encoder needs a native numeric type. Keep long decimals as text to preserve every digit. */
    private static function xlsxCell(ReportLayoutColumnData $column, int|float|string $value): int|float|string
    {
        if ($column->money && is_string($value) && preg_match('/^-?\d{1,12}\.\d{2}$/D', $value)) {
            return (float) $value;
        }

        return SpreadsheetCell::value($value);
    }
}
