<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;

/**
 * Every room housekeeping needs on the date, in a fixed group order. The rows keep their order, so the headers do not
 * sort; the grouping and ordering live in `HouseStatusRows`.
 */
final class HouseStatusReport extends AbstractReport implements HasTotals
{
    public function __construct(private HouseStatusRows $rows) {}

    public function key(): ReportKey
    {
        return ReportKey::HouseStatus;
    }

    public function label(): string
    {
        return __('House status');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::FrontDesk;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function maxRangeDays(): ?int
    {
        return null;
    }

    public function defaultSort(): string
    {
        return 'group';
    }

    public function fixedOrder(): bool
    {
        return true;
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('group', __('Group'), ColumnAlign::Left),
            new ReportColumn('room', __('Room'), ColumnAlign::Left),
            new ReportColumn('type', __('Type'), ColumnAlign::Left),
            new ReportColumn('pax', __('Pax'), ColumnAlign::Right),
            new ReportColumn('flags', __('Flags'), ColumnAlign::Left),
            new ReportColumn('remark', __('Remark'), ColumnAlign::Left),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        return $this->rows->build($property, $filters->from, $rowKeys);
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        return new ReportTotals([
            'group' => null,
            'room' => null,
            'type' => null,
            'pax' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['pax'], $rows)),
            'flags' => null,
            'remark' => null,
        ]);
    }
}
