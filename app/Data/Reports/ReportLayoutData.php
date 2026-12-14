<?php

declare(strict_types=1);

namespace App\Data\Reports;

use App\Enums\Reports\PageOrientation;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * The resolved layout of a report: its orientation and every column in order, each with its visibility and alignment.
 * The screen, the PDF and the exports all read this one object.
 */
final class ReportLayoutData extends Data
{
    /**
     * @param  list<ReportLayoutColumnData>  $columns
     */
    public function __construct(
        public PageOrientation $orientation,
        #[DataCollectionOf(ReportLayoutColumnData::class)]
        public array $columns,
    ) {}

    /**
     * @return list<ReportLayoutColumnData>
     */
    public function visibleColumns(): array
    {
        return array_values(array_filter($this->columns, static fn (ReportLayoutColumnData $column): bool => $column->visible));
    }

    /**
     * @return list<string>
     */
    public function visibleKeys(): array
    {
        return array_map(static fn (ReportLayoutColumnData $column): string => $column->key, $this->visibleColumns());
    }
}
