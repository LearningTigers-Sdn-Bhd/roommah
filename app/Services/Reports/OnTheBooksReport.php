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
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rooms on books › On the books: one row for each date with the rooms full that morning, the arrivals, departures and
 * group arrivals, the rooms booked for the night, occupancy, ARR and the booked room revenue. It counts the overnight
 * units that hold inventory as they stand now, so a past date shows what stayed and a future date what is on the books.
 */
final class OnTheBooksReport extends AbstractReport implements HasTotals
{
    public function __construct(
        private BookedNightCounts $nightCounts,
        private RoomSupply $roomSupply,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::OnTheBooks;
    }

    public function label(): string
    {
        return __('On the books');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Revenue;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function maxRangeDays(): int
    {
        return 366;
    }

    public function defaultSort(): string
    {
        return 'date';
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('date', __('Date'), ColumnAlign::Left),
            new ReportColumn('in_house', __('In-house'), ColumnAlign::Right),
            new ReportColumn('arrivals', __('Arrivals'), ColumnAlign::Right),
            new ReportColumn('departures', __('Departures'), ColumnAlign::Right),
            new ReportColumn('group_arrivals', __('Group arrivals'), ColumnAlign::Right),
            new ReportColumn('rooms_on_books', __('Rooms on books'), ColumnAlign::Right),
            new ReportColumn('complimentary', __('Complimentary'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('available', __('Available rooms'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right),
            new ReportColumn('arr', __('ARR'), ColumnAlign::Right, money: true),
            new ReportColumn('room_revenue', __('Room revenue'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $from = CarbonImmutable::parse($filters->from);
        $to = CarbonImmutable::parse($filters->to);
        $nights = $this->nightCounts->between($property, $from->subDay(), $to, UnitStatus::holdingInventory());
        $supply = $this->roomSupply->between($property, $from, $to);
        $arrivals = $this->movements($property, 'arrival_date', $from, $to);
        $departures = $this->movements($property, 'departure_date', $from, $to);
        $wanted = $rowKeys === null ? null : array_map('strval', $rowKeys);
        $rows = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();

            if ($wanted !== null && ! in_array($date, $wanted, true)) {
                continue;
            }

            $sold = $nights[$date]['sold'] ?? 0;
            $complimentary = $nights[$date]['complimentary'] ?? 0;
            $revenue = BigDecimal::of($nights[$date]['paid_amount'] ?? '0');
            $available = $supply[$date] ?? 0;
            $cells = [
                'date' => $day->format('j M Y'),
                'in_house' => (string) ($nights[$day->subDay()->toDateString()]['sold'] ?? 0),
                'arrivals' => (string) ($arrivals[$date]['units'] ?? 0),
                'departures' => (string) ($departures[$date]['units'] ?? 0),
                'group_arrivals' => (string) ($arrivals[$date]['group_units'] ?? 0),
                'rooms_on_books' => (string) $sold,
                'complimentary' => (string) $complimentary,
                'available' => (string) $available,
                'occupancy' => Money::percent($sold, $available),
                'arr' => Money::display(Money::perUnit($revenue, $sold - $complimentary)),
                'room_revenue' => Money::display(Money::format($revenue)),
            ];
            $rows[] = new ArrayReportRow($date, $cells, [
                'date' => $date,
                'in_house' => (int) $cells['in_house'],
                'arrivals' => (int) $cells['arrivals'],
                'departures' => (int) $cells['departures'],
                'group_arrivals' => (int) $cells['group_arrivals'],
                'rooms_on_books' => $sold,
                'complimentary' => $complimentary,
                'available' => $available,
                'occupancy' => $cells['occupancy'],
                'arr' => Money::perUnit($revenue, $sold - $complimentary),
                'room_revenue' => Money::format($revenue),
            ]);
        }

        return $rows;
    }

    /**
     * @param  'arrival_date'|'departure_date'  $column
     * @return array<string, array{units: int, group_units: int}>
     */
    private function movements(Property $property, string $column, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('reservation_units')
            ->join('reservations', 'reservations.id', '=', 'reservation_units.reservation_id')
            ->where('reservation_units.property_id', $property->id)
            ->where('reservation_units.stay_type', StayType::Overnight->value)
            ->whereIn('reservation_units.status', array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->whereBetween("reservation_units.{$column}", [$from->toDateString(), $to->toDateString()])
            ->groupBy("reservation_units.{$column}")
            ->selectRaw("reservation_units.{$column} as date, COUNT(*) as units, COUNT(*) FILTER (WHERE reservations.group_name IS NOT NULL) as group_units")
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->date => [
                'units' => (int) $row->units,
                'group_units' => (int) $row->group_units,
            ]])
            ->all();
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $sum = static fn (string $key): int => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()[$key], $rows));
        $revenue = array_reduce(
            $rows,
            static fn (BigDecimal $sum, ReportRow $row): BigDecimal => $sum->plus((string) $row->values()['room_revenue']),
            BigDecimal::zero(),
        );
        $sold = $sum('rooms_on_books');

        return new ReportTotals([
            'date' => null,
            'in_house' => null,
            'arrivals' => $sum('arrivals'),
            'departures' => $sum('departures'),
            'group_arrivals' => $sum('group_arrivals'),
            'rooms_on_books' => $sold,
            'complimentary' => $sum('complimentary'),
            'available' => $sum('available'),
            'occupancy' => Money::percent($sold, $sum('available')),
            'arr' => Money::perUnit($revenue, $sold - $sum('complimentary')),
            'room_revenue' => Money::format($revenue),
        ]);
    }
}
