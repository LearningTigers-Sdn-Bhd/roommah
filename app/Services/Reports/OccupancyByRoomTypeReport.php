<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\NightAudit\StatisticsCalculator;
use Illuminate\Support\Facades\DB;

/**
 * One row for each room type, summed over the same dates as Occupancy: the closed dates read their
 * `daily_room_type_statistics` snapshot and the open business date is worked out now. A date after the open date has
 * no figures, and a room type with no available nights in the range is left out. Day use is never counted.
 */
final class OccupancyByRoomTypeReport extends AbstractReport implements HasTotals
{
    public function __construct(
        private CurrentBusinessDate $businessDate,
        private StatisticsCalculator $calculator,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::OccupancyByRoomType;
    }

    public function label(): string
    {
        return __('Occupancy by room type');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Revenue;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Portrait;
    }

    public function maxRangeDays(): int
    {
        return 366;
    }

    public function defaultSort(): string
    {
        return 'room_type';
    }

    /** @return list<ReportColumn> */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('room_type', __('Room type'), ColumnAlign::Left),
            new ReportColumn('available', __('Available nights'), ColumnAlign::Right),
            new ReportColumn('sold', __('Sold nights'), ColumnAlign::Right),
            new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  Room type ids.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $open = $this->businessDate->date($property);
        $lastClosed = $open === null ? $filters->to : min($open->subDay()->toDateString(), $filters->to);
        $figures = [];

        DB::table('daily_room_type_statistics')
            ->where('property_id', $property->id)
            ->whereBetween('business_date', [$filters->from, $lastClosed])
            ->groupBy('room_type_id')
            ->selectRaw('room_type_id, SUM(available) as available, SUM(sold) as sold')
            ->get()
            ->each(static function (object $row) use (&$figures): void {
                $figures[(int) $row->room_type_id] = ['available' => (int) $row->available, 'sold' => (int) $row->sold];
            });

        if ($open !== null && $open->toDateString() >= $filters->from && $open->toDateString() <= $filters->to) {
            foreach ($this->calculator->forDate($property, $open, '0.00', '0.00')['roomTypes'] as $typeId => $live) {
                $figures[$typeId]['available'] = ($figures[$typeId]['available'] ?? 0) + (int) $live['available'];
                $figures[$typeId]['sold'] = ($figures[$typeId]['sold'] ?? 0) + (int) $live['sold'];
            }
        }

        $wanted = $rowKeys === null ? null : array_map(strval(...), $rowKeys);
        $rows = [];

        foreach (RoomType::query()->where('property_id', $property->id)->orderBy('position')->orderBy('id')->get(['id', 'name']) as $type) {
            $day = $figures[$type->id] ?? null;

            if ($day === null || $day['available'] === 0 || ($wanted !== null && ! in_array((string) $type->id, $wanted, true))) {
                continue;
            }

            $values = [
                'room_type' => $type->name,
                'available' => $day['available'],
                'sold' => $day['sold'],
                'occupancy' => Money::percent($day['sold'], $day['available']),
            ];
            $rows[] = new ArrayReportRow($type->id, array_map(strval(...), $values), $values);
        }

        return $rows;
    }

    /** @param list<ReportRow> $rows */
    public function totals(array $rows): ReportTotals
    {
        $available = array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['available'], $rows));
        $sold = array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['sold'], $rows));

        return new ReportTotals([
            'room_type' => null,
            'available' => $available,
            'sold' => $sold,
            'occupancy' => Money::percent($sold, $available),
        ]);
    }
}
