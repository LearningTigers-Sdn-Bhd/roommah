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
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who cleaned which room and when: one row per cleaning whose date is in the range. Times show in the property time
 * zone. An unfinished cleaning has no out time and adds no minutes. Archived rooms and staff keep their rows.
 */
final class HousekeepingLogReport extends AbstractReport implements HasTotals
{
    public function key(): ReportKey
    {
        return ReportKey::HousekeepingLog;
    }

    public function label(): string
    {
        return __('Housekeeping log');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::FrontDesk;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Portrait;
    }

    public function maxRangeDays(): int
    {
        return 31;
    }

    public function defaultSort(): string
    {
        return 'date';
    }

    /** @return list<ReportColumn> */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('date', __('Date'), ColumnAlign::Left),
            new ReportColumn('room', __('Room'), ColumnAlign::Left),
            new ReportColumn('room_type', __('Room type'), ColumnAlign::Left),
            new ReportColumn('housekeeper', __('Housekeeper'), ColumnAlign::Left),
            new ReportColumn('in', __('In'), ColumnAlign::Left),
            new ReportColumn('out', __('Out'), ColumnAlign::Left),
            new ReportColumn('minutes', __('Minutes'), ColumnAlign::Right),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  Cleaning ids.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $timeZone = (string) ($property->loadMissing('settings')->settings->time_zone ?? config('app.timezone'));

        return array_values(RoomCleaning::query()
            ->where('property_id', $property->id)
            ->whereBetween('date', [$filters->from, $filters->to])
            ->when($rowKeys !== null, static fn (Builder $query) => $query->whereIn('id', array_map(intval(...), $rowKeys ?? [])))
            ->with(['housekeeper:id,name', 'room:id,number,room_type_id', 'room.roomType:id,name'])
            ->orderBy('date')
            ->orderBy('started_at')
            ->orderBy('id')
            ->get()
            ->map(static function (RoomCleaning $cleaning) use ($timeZone): ArrayReportRow {
                $minutes = $cleaning->finished_at === null ? null : (int) $cleaning->started_at->diffInMinutes($cleaning->finished_at);
                $values = [
                    'date' => $cleaning->date->toDateString(),
                    'room' => $cleaning->room->number,
                    'room_type' => $cleaning->room->roomType->name,
                    'housekeeper' => $cleaning->housekeeper->name,
                    'in' => $cleaning->started_at->setTimezone($timeZone)->format('H:i'),
                    'out' => (string) $cleaning->finished_at?->setTimezone($timeZone)->format('H:i'),
                    'minutes' => $minutes ?? '',
                ];

                return new ArrayReportRow($cleaning->id, [
                    ...array_map(strval(...), $values),
                    'date' => $cleaning->date->format('j M Y'),
                ], $values);
            })
            ->all());
    }

    /** @param list<ReportRow> $rows */
    public function totals(array $rows): ReportTotals
    {
        return new ReportTotals([
            'date' => null,
            'room' => null,
            'room_type' => null,
            'housekeeper' => null,
            'in' => null,
            'out' => null,
            'minutes' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['minutes'], $rows)),
        ]);
    }
}
