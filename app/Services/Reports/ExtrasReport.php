<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Models\Property\Property;

abstract class ExtrasReport extends AbstractReport implements HasTotals
{
    /** @return array<string,string> */
    abstract protected function headings(): array;

    public function category(): ReportCategory
    {
        return ReportCategory::FrontDesk;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function defaultSort(): string
    {
        return 'date';
    }

    public function maxRangeDays(): ?int
    {
        return null;
    }

    /** @return list<ReportColumn> */
    public function columns(Property $property): array
    {
        $columns = [];
        foreach ($this->headings() as $name => $label) {
            $columns[] = new ReportColumn($name, $label, in_array($name, ['adults', 'children', 'total'], true) ? ColumnAlign::Right : ColumnAlign::Left);
        }

        return $columns;
    }

    /** @param array<int|string,array<string,int|string>> $values
     * @param  list<int|string>|null  $keys
     * @return list<ReportRow>
     */
    protected function selected(array $values, ?array $keys): array
    {
        if ($keys !== null) {
            $values = array_intersect_key($values, array_flip($keys));
        }
        $rows = [];
        foreach ($values as $key => $row) {
            $rows[] = new ArrayReportRow($key, array_map(strval(...), $row), $row);
        }

        return $rows;
    }

    public function totals(array $rows): ReportTotals
    {
        $values = array_map(fn (ReportRow $row): array => $row->values(), $rows);
        $figures = [];
        foreach (['adults', 'children', 'total'] as $key) {
            if (isset($this->headings()[$key])) {
                $figures[$key] = (int) array_sum(array_column($values, $key));
            }
        }

        return new ReportTotals($figures);
    }
}
