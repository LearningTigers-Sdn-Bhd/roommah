<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Catalogues\SystemTransactionCode as Code;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\NightAudit\StatisticsCalculator;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Occupancy, ADR and RevPAR: one row for each business date in the range. A closed date reads its `daily_statistics`
 * snapshot, which the night audit writes once and never changes. The open business date is worked out now by the
 * statistics calculator and marked Live. A date after the open date is left out, and so is a closed date with no
 * snapshot. Room revenue is read from the ledger for every date; day use is never in occupancy, ADR or RevPAR, and ADR
 * leaves complimentary rooms out.
 */
final class OccupancyReport extends AbstractReport implements HasTotals
{
    public function __construct(
        private CurrentBusinessDate $businessDate,
        private StatisticsCalculator $calculator,
        private RevenueLedger $ledger,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::Occupancy;
    }

    public function label(): string
    {
        return __('Occupancy');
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
            new ReportColumn('available', __('Rooms available'), ColumnAlign::Right),
            new ReportColumn('sold', __('Rooms sold'), ColumnAlign::Right),
            new ReportColumn('complimentary', __('Complimentary'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right),
            new ReportColumn('adr', __('ADR'), ColumnAlign::Right, defaultVisible: false, money: true),
            new ReportColumn('revpar', __('RevPAR'), ColumnAlign::Right, defaultVisible: false, money: true),
            new ReportColumn('revenue', __('Room revenue'), ColumnAlign::Right, defaultVisible: false, money: true),
            new ReportColumn('day_use_sold', __('Day use sold'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('day_use_revenue', __('Day use revenue'), ColumnAlign::Right, defaultVisible: false, money: true),
            new ReportColumn('arrivals', __('Arrivals'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('departures', __('Departures'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('no_shows', __('No-shows'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('guests', __('In-house guests'), ColumnAlign::Right, defaultVisible: false),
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
        $lastClosed = $open === null ? $to : $open->subDay()->min($to);
        $lastWithFigures = $open === null ? $to : $open->min($to);
        $revenue = $this->ledger->codeRevenueBetween($property, Code::RoomRevenue, $from, $lastWithFigures);
        $dayUse = $this->ledger->codeRevenueBetween($property, Code::DayUseRevenue, $from, $lastWithFigures);
        $rows = [];

        $statistics = DB::table('daily_statistics')
            ->where('property_id', $property->id)
            ->whereBetween('business_date', [$from->toDateString(), $lastClosed->toDateString()])
            ->orderBy('business_date')
            ->get();

        foreach ($statistics as $statistic) {
            $date = (string) $statistic->business_date;
            $rows[] = $this->row(
                $date,
                (int) $statistic->rooms_available + (int) $statistic->beds_available,
                (int) $statistic->rooms_sold + (int) $statistic->beds_sold,
                (int) $statistic->complimentary_sold,
                $revenue[$date] ?? '0.00',
                $dayUse[$date] ?? '0.00',
                (int) $statistic->day_use_sold,
                (int) $statistic->arrivals,
                (int) $statistic->departures,
                (int) $statistic->no_shows,
                (int) $statistic->in_house_guests,
                false,
            );
        }

        if ($open !== null && $open->betweenIncluded($from, $to)) {
            $figures = $this->calculator->forDate($property, $open, $revenue[$open->toDateString()] ?? '0.00', $dayUse[$open->toDateString()] ?? '0.00')['totals'];
            $rows[] = $this->row(
                $open->toDateString(),
                (int) $figures['rooms_available'] + (int) $figures['beds_available'],
                (int) $figures['rooms_sold'] + (int) $figures['beds_sold'],
                (int) $figures['complimentary_sold'],
                (string) $figures['room_revenue'],
                (string) $figures['day_use_revenue'],
                (int) $figures['day_use_sold'],
                (int) $figures['arrivals'],
                (int) $figures['departures'],
                (int) $figures['no_shows'],
                (int) $figures['in_house_guests'],
                true,
            );
        }

        if ($rowKeys !== null) {
            $wanted = array_map('strval', $rowKeys);
            $rows = array_values(array_filter($rows, static fn (ReportRow $row): bool => in_array((string) $row->key, $wanted, true)));
        }

        return $rows;
    }

    private function row(string $date, int $available, int $sold, int $complimentary, string $revenue, string $dayUseRevenue, int $dayUseSold, int $arrivals, int $departures, int $noShows, int $guests, bool $live): ReportRow
    {
        $paid = $sold - $complimentary;
        $cells = [
            'date' => CarbonImmutable::parse($date)->format('j M Y').($live ? ' (live)' : ''),
            'available' => (string) $available,
            'sold' => (string) $sold,
            'complimentary' => (string) $complimentary,
            'occupancy' => Money::percent($sold, $available),
            'adr' => Money::display(Money::perUnit(BigDecimal::of($revenue), $paid)),
            'revpar' => Money::display(Money::perUnit(BigDecimal::of($revenue), $available)),
            'revenue' => Money::display($revenue),
            'day_use_sold' => (string) $dayUseSold,
            'day_use_revenue' => Money::display($dayUseRevenue),
            'arrivals' => (string) $arrivals,
            'departures' => (string) $departures,
            'no_shows' => (string) $noShows,
            'guests' => (string) $guests,
        ];

        return new ArrayReportRow($date, $cells, [
            'date' => $date,
            'available' => $available,
            'sold' => $sold,
            'complimentary' => $complimentary,
            'occupancy' => Money::percent($sold, $available),
            'adr' => Money::perUnit(BigDecimal::of($revenue), $paid),
            'revpar' => Money::perUnit(BigDecimal::of($revenue), $available),
            'revenue' => Money::format($revenue),
            'day_use_sold' => $dayUseSold,
            'day_use_revenue' => Money::format($dayUseRevenue),
            'arrivals' => $arrivals,
            'departures' => $departures,
            'no_shows' => $noShows,
            'guests' => $guests,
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
            'revenue' => __('Room revenue'),
        ], $filters, $this);
    }

    /**
     * Every count and amount is summed; occupancy, ADR and RevPAR are worked out again from the sums. In-house guests
     * have no total: each date counts the same guests again.
     *
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $sum = static fn (string $key): int => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()[$key], $rows));
        $money = static fn (string $key): BigDecimal => array_reduce(
            $rows,
            static fn (BigDecimal $sum, ReportRow $row): BigDecimal => $sum->plus((string) $row->values()[$key]),
            BigDecimal::zero(),
        );
        $available = $sum('available');
        $sold = $sum('sold');
        $revenue = $money('revenue');

        return new ReportTotals([
            'date' => null,
            'available' => $available,
            'sold' => $sold,
            'complimentary' => $sum('complimentary'),
            'occupancy' => Money::percent($sold, $available),
            'adr' => Money::perUnit($revenue, $sold - $sum('complimentary')),
            'revpar' => Money::perUnit($revenue, $available),
            'revenue' => Money::format($revenue),
            'day_use_sold' => $sum('day_use_sold'),
            'day_use_revenue' => Money::format($money('day_use_revenue')),
            'arrivals' => $sum('arrivals'),
            'departures' => $sum('departures'),
            'no_shows' => $sum('no_shows'),
            'guests' => null,
        ]);
    }
}
