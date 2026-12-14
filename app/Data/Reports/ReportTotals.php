<?php

declare(strict_types=1);

namespace App\Data\Reports;

use Spatie\LaravelData\Data;

/**
 * The one total row of a report, keyed by column key. A figure is a count (int), a money or percent amount (a decimal
 * string with two decimals) or null when the column has no total. The label ("Total" unless given) goes in the first
 * visible column that has no figure.
 */
final class ReportTotals extends Data
{
    /**
     * @param  array<string, int|string|null>  $figures
     */
    public function __construct(public array $figures, public ?string $label = null) {}

    /**
     * @param  list<ReportLayoutColumnData>  $columns
     * @return array<string, string>
     */
    public function cellsFor(array $columns): array
    {
        $cells = [];
        $labelKey = $this->labelKey($columns);

        foreach ($columns as $column) {
            $figure = $this->figures[$column->key] ?? null;

            $cells[$column->key] = match (true) {
                $figure === null => $column->key === $labelKey ? ($this->label ?? (string) __('Total')) : '',
                is_int($figure) => (string) $figure,
                default => number_format((float) $figure, 2, '.', ''),
            };
        }

        return $cells;
    }

    /**
     * @param  list<ReportLayoutColumnData>  $columns
     * @return array<string, int|float|string>
     */
    public function valuesFor(array $columns): array
    {
        $values = [];
        $labelKey = $this->labelKey($columns);

        foreach ($columns as $column) {
            $figure = $this->figures[$column->key] ?? null;

            if ($figure === null) {
                $values[$column->key] = $column->key === $labelKey ? ($this->label ?? (string) __('Total')) : '';

                continue;
            }

            $values[$column->key] = is_int($figure) ? $figure : round((float) $figure, 2);
        }

        return $values;
    }

    /**
     * @param  list<ReportLayoutColumnData>  $columns
     */
    private function labelKey(array $columns): ?string
    {
        foreach ($columns as $column) {
            if (($this->figures[$column->key] ?? null) === null) {
                return $column->key;
            }
        }

        return null;
    }
}
