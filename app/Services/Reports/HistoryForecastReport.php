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
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * History & forecast: one row for each date of the range. A closed date is Actual and reads its `daily_statistics`
 * snapshot; the open business date is Today and a later date is Forecast, both built from the books on hand. Actual
 * money is posted; Today is posted plus the forecast of what is not yet posted; a later date is the forecast only, and
 * has no receipts. A charge already posted is never forecast again. ADR leaves complimentary nights out.
 */
final class HistoryForecastReport extends AbstractReport implements HasTotals
{
    public function __construct(
        private CurrentBusinessDate $businessDate,
        private HistoryForecastMoney $money,
        private BookedNightCounts $nightCounts,
        private ChargeForecast $chargeForecast,
        private RoomSupply $roomSupply,
        private BookedMovementCounts $movements,
        private BlockedUnitCounts $blockedUnits,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::HistoryForecast;
    }

    public function label(): string
    {
        return __('History & forecast');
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

    /** @return list<ReportColumn> */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('date', __('Date'), ColumnAlign::Left),
            new ReportColumn('basis', __('Basis'), ColumnAlign::Left),
            new ReportColumn('available', __('Available'), ColumnAlign::Right),
            new ReportColumn('sold', __('Occupied'), ColumnAlign::Right),
            new ReportColumn('complimentary', __('Complimentary'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right),
            new ReportColumn('adr', __('ADR'), ColumnAlign::Right, money: true),
            new ReportColumn('revpar', __('RevPAR'), ColumnAlign::Right, money: true),
            new ReportColumn('pax', __('Pax'), ColumnAlign::Right),
            new ReportColumn('room_charges', __('Room revenue'), ColumnAlign::Right, money: true),
            new ReportColumn('food_revenue', __('F&B revenue'), ColumnAlign::Right, defaultVisible: false, money: true),
            new ReportColumn('other_revenue', __('Other revenue'), ColumnAlign::Right, defaultVisible: false, money: true),
            new ReportColumn('tax', __('Tax'), ColumnAlign::Right, money: true),
            new ReportColumn('receipts', __('Receipts'), ColumnAlign::Right, defaultVisible: false, money: true),
            new ReportColumn('arrivals', __('Arrivals'), ColumnAlign::Right),
            new ReportColumn('departures', __('Departures'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('day_use', __('Day use'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('no_shows', __('No-shows'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('house_use', __('House use'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('out_of_order', __('Out of order'), ColumnAlign::Right, defaultVisible: false),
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
        $open = $this->businessDate->date($property);
        $lastActual = $open === null ? null : $open->subDay()->min($to);
        $firstForward = $open === null ? $from : $open->max($from);
        $rows = [];

        if ($lastActual !== null && $lastActual->gte($from)) {
            array_push($rows, ...$this->actualRows($property, $from, $lastActual));
        }

        if ($firstForward->lte($to)) {
            array_push($rows, ...$this->forwardRows($property, $firstForward, $to, $open));
        }

        if ($rowKeys !== null) {
            $wanted = array_map('strval', $rowKeys);
            $rows = array_values(array_filter($rows, static fn (ReportRow $row): bool => in_array((string) $row->key, $wanted, true)));
        }

        return $rows;
    }

    /** @return list<ReportRow> */
    private function actualRows(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $money = $this->money->postedMoney($property, $from, $to);
        $blocked = $this->blockedUnits->between($property, $from, $to, closed: true);
        $statistics = DB::table('daily_statistics')
            ->where('property_id', $property->id)
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('business_date')
            ->get();
        $rows = [];

        foreach ($statistics as $statistic) {
            $date = (string) $statistic->business_date;
            $figures = $money[$date] ?? ['room' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'other' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'receipts' => null];
            $rows[] = $this->row(
                $date,
                __('Actual'),
                (int) $statistic->rooms_available + (int) $statistic->beds_available,
                (int) $statistic->rooms_sold + (int) $statistic->beds_sold,
                (int) $statistic->complimentary_sold,
                (int) $statistic->in_house_guests,
                $figures,
                (int) $statistic->arrivals,
                (int) $statistic->departures,
                (int) $statistic->day_use_sold,
                (int) $statistic->no_shows,
                $blocked[$date] ?? null,
            );
        }

        return $rows;
    }

    /** @return list<ReportRow> */
    private function forwardRows(Property $property, CarbonImmutable $from, CarbonImmutable $to, ?CarbonImmutable $open): array
    {
        $supply = $this->roomSupply->between($property, $from, $to);
        $counts = $this->nightCounts->between($property, $from, $to, UnitStatus::holdingInventory());
        $movements = $this->movements->between($property, $from, $to);
        $blocked = $this->blockedUnits->between($property, $from, $to, closed: false);
        $forecast = $this->chargeForecast->between($property, $from, $to);
        $posted = $open !== null && $open->betweenIncluded($from, $to) ? $this->money->postedMoney($property, $open, $open) : [];
        $rows = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $isToday = $open !== null && $day->isSameDay($open);
            $figures = $this->money->combine($posted[$date] ?? null, $forecast[$date] ?? null);
            $rows[] = $this->row(
                $date,
                $isToday ? __('Today') : __('Forecast'),
                $supply[$date] ?? 0,
                $counts[$date]['sold'] ?? 0,
                $counts[$date]['complimentary'] ?? 0,
                $counts[$date]['pax'] ?? 0,
                $figures,
                $movements['arrivals'][$date] ?? 0,
                $movements['departures'][$date] ?? 0,
                $movements['day_use'][$date] ?? 0,
                $isToday ? $this->noShows($property, $day) : null,
                $blocked[$date] ?? null,
            );
        }

        return $rows;
    }

    /**
     * @param  array{room: BigDecimal, food: BigDecimal, other: BigDecimal, tax: BigDecimal, receipts: ?string}|null  $money
     * @param  array{house_use: int, out_of_order: int}|null  $blocked
     */
    private function row(string $date, string $basis, int $available, int $sold, int $complimentary, int $pax, ?array $money, int $arrivals, int $departures, int $dayUse, ?int $noShows, ?array $blocked): ReportRow
    {
        $room = $money['room'] ?? BigDecimal::zero();
        $food = $money['food'] ?? BigDecimal::zero();
        $other = $money['other'] ?? BigDecimal::zero();
        $tax = $money['tax'] ?? BigDecimal::zero();
        $receipts = $money['receipts'] ?? null;
        $values = [
            'date' => $date,
            'basis' => $basis,
            'available' => $available,
            'sold' => $sold,
            'complimentary' => $complimentary,
            'occupancy' => Money::percent($sold, $available),
            'adr' => Money::perUnit($room, $sold - $complimentary),
            'revpar' => Money::perUnit($room, $available),
            'pax' => $pax,
            'room_charges' => Money::format($room),
            'food_revenue' => Money::format($food),
            'other_revenue' => Money::format($other),
            'tax' => Money::format($tax),
            'receipts' => $receipts === null ? '' : Money::format($receipts),
            'arrivals' => $arrivals,
            'departures' => $departures,
            'day_use' => $dayUse,
            'no_shows' => $noShows ?? '',
            'house_use' => $blocked['house_use'] ?? 0,
            'out_of_order' => $blocked['out_of_order'] ?? 0,
        ];
        $cells = array_map(strval(...), $values);
        $cells['date'] = CarbonImmutable::parse($date)->format('j M Y');
        $cells['occupancy'] = Money::percent($sold, $available);
        $cells['receipts'] = $receipts === null ? '—' : Money::display($receipts);
        $cells['no_shows'] = $noShows === null ? '—' : (string) $noShows;

        return new ArrayReportRow($date, $cells, $values);
    }

    private function noShows(Property $property, CarbonImmutable $date): int
    {
        return (int) DB::table('reservation_units')->where('property_id', $property->id)
            ->where('status', UnitStatus::NoShow->value)->where('arrival_date', $date->toDateString())->count();
    }

    /** @param list<ReportRow> $rows */
    public function totals(array $rows): ReportTotals
    {
        $sum = static fn (string $key): int => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()[$key], $rows));
        $money = static fn (string $key): BigDecimal => array_reduce(
            $rows,
            static fn (BigDecimal $sum, ReportRow $row): BigDecimal => ($row->values()[$key] ?? '') === ''
                ? $sum
                : $sum->plus((string) $row->values()[$key]),
            BigDecimal::zero(),
        );
        $available = $sum('available');
        $sold = $sum('sold');
        $room = $money('room_charges');
        $hasNoShows = array_filter($rows, static fn (ReportRow $row): bool => $row->values()['no_shows'] !== '') !== [];

        return new ReportTotals([
            'date' => null,
            'basis' => null,
            'available' => $available,
            'sold' => $sold,
            'complimentary' => $sum('complimentary'),
            'occupancy' => Money::percent($sold, $available),
            'adr' => Money::perUnit($room, $sold - $sum('complimentary')),
            'revpar' => Money::perUnit($room, $available),
            'pax' => $sum('pax'),
            'room_charges' => Money::format($room),
            'food_revenue' => Money::format($money('food_revenue')),
            'other_revenue' => Money::format($money('other_revenue')),
            'tax' => Money::format($money('tax')),
            'receipts' => Money::format($money('receipts')),
            'arrivals' => $sum('arrivals'),
            'departures' => $sum('departures'),
            'day_use' => $sum('day_use'),
            'no_shows' => $hasNoShows ? $sum('no_shows') : null,
            'house_use' => $sum('house_use'),
            'out_of_order' => $sum('out_of_order'),
        ]);
    }

    /**
     * @param  list<ReportRow>  $rows
     * @return array<string, mixed>
     */
    public function chart(Property $property, ReportFilters $filters, array $rows): array
    {
        return (new RoomStatsChart)->make($rows, [
            'occupancy' => __('Occupancy %'),
            'adr' => __('ADR'),
            'revpar' => __('RevPAR'),
            'room_charges' => __('Room revenue'),
        ], $filters, $this);
    }
}
