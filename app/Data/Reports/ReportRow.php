<?php

declare(strict_types=1);

namespace App\Data\Reports;

/**
 * A row of a report that can print as text or go into a spreadsheet. The screen and the PDF read `cells()`; the
 * spreadsheet reads `values()`. Both are keyed by column key.
 */
interface ReportRow
{
    public int|string $key { get; }

    /**
     * The display text of each column.
     *
     * @return array<string, string>
     */
    public function cells(): array;

    /**
     * The typed value of each column for a spreadsheet: money as exact decimals and counts as integers, dates as `Y-m-d`, everything else
     * as text.
     *
     * @return array<string, int|float|string>
     */
    public function values(): array;
}
