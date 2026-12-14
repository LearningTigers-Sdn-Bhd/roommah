<?php

declare(strict_types=1);

namespace App\Data\Reports;

/**
 * A report row built from two maps keyed by column: the display cells and the typed spreadsheet values. The money
 * reports use it because their columns are worked out at read time (one column per tax, for example).
 */
final readonly class ArrayReportRow implements ReportRow
{
    /**
     * @param  array<string, string>  $cells
     * @param  array<string, int|float|string>  $values
     */
    public function __construct(
        public int|string $key,
        private array $cells,
        private array $values,
    ) {}

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return $this->cells;
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return $this->values;
    }
}
