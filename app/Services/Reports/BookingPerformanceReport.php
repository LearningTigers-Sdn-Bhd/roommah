<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\BookingPerformanceRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportGroup;
use App\Enums\Reports\ReportKey;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bookings made in the dates, by booking date, with their room nights, room revenue, ADR and lead time, grouped by room
 * type, source, rate plan, status or booking date. Only overnight units count. A booking with units in two groups
 * counts in both rows and once in the total. Cancelled and no-show units count only when grouped by status. A walk-in
 * (booked on its arrival day) has no lead time.
 */
final class BookingPerformanceReport extends AbstractReport implements HasTotals
{
    public function key(): ReportKey
    {
        return ReportKey::BookingPerformance;
    }

    public function label(): string
    {
        return __('Booking performance');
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
        return '-revenue';
    }

    /**
     * @return list<ReportGroup>
     */
    public function groups(): array
    {
        return [ReportGroup::RoomType, ReportGroup::Source, ReportGroup::RatePlan, ReportGroup::Status, ReportGroup::BookingDate];
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('group', __('Group'), ColumnAlign::Left),
            new ReportColumn('bookings', __('Bookings'), ColumnAlign::Right),
            new ReportColumn('room_nights', __('Room nights'), ColumnAlign::Right),
            new ReportColumn('revenue', __('Revenue'), ColumnAlign::Right, money: true),
            new ReportColumn('adr', __('ADR'), ColumnAlign::Right, money: true),
            new ReportColumn('lead_time', __('Lead time'), ColumnAlign::Right),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $group = $filters->group ?? ReportGroup::RoomType;
        $zone = $property->loadMissing('settings')->settings->time_zone ?? config('app.timezone');
        $start = CarbonImmutable::parse($filters->from, $zone)->startOfDay();
        $end = CarbonImmutable::parse($filters->to, $zone)->addDay()->startOfDay();
        $units = DB::table('reservation_units as units')
            ->join('reservations as bookings', 'bookings.id', '=', 'units.reservation_id')
            ->leftJoin('rate_plans', 'rate_plans.id', '=', 'units.rate_plan_id')
            ->join('unit_nights', 'unit_nights.reservation_unit_id', '=', 'units.id')
            ->where('units.property_id', $property->id)
            ->where('bookings.property_id', $property->id)
            ->where(static fn ($q) => $q->whereNull('units.rate_plan_id')->orWhere('rate_plans.property_id', $property->id))
            ->where('units.stay_type', StayType::Overnight->value)
            ->where('bookings.created_at', '>=', $start->utc())
            ->where('bookings.created_at', '<', $end->utc())
            ->when($group !== ReportGroup::Status, static fn ($q) => $q->whereIn('units.status', UnitStatus::holdingInventory()))
            ->groupBy('units.id', 'bookings.id', 'rate_plans.id')
            ->selectRaw('bookings.id as booking, units.room_type_id, bookings.booking_source_id, units.status, units.rate_plan_id, units.arrival_date')
            ->selectRaw("timezone(?, timezone('UTC', bookings.created_at))::date as booked", [$zone])
            ->selectRaw('COUNT(*) as nights, SUM(unit_nights.amount) as amount, rate_plans.is_complimentary as complimentary');

        $grouping = BookingPerformanceGrouping::for($group);
        $results = DB::query()->fromSub($units, 'stays')
            ->select($grouping->column.' as group_key')
            ->selectRaw('array_agg(distinct booking) as ids')
            ->selectRaw('SUM(nights) as room_nights, SUM(amount) as revenue, SUM(CASE WHEN complimentary THEN 0 ELSE nights END) as paid_nights')
            ->selectRaw('SUM(GREATEST(0, arrival_date - booked)) as lead_days, COUNT(*) FILTER (WHERE arrival_date > booked) as lead_units')
            ->groupBy('group_key')->orderByDesc('revenue')->orderBy('group_key')->get();
        $labels = $grouping->labels($property, array_values($results->pluck('group_key')->all()));
        $wanted = $rowKeys === null ? null : array_fill_keys($rowKeys, true);
        $rows = [];

        foreach ($results as $result) {
            $key = $group->value.':'.$result->group_key;
            if ($wanted === null || isset($wanted[$key])) {
                $rows[] = new BookingPerformanceRow($key, $labels[$result->group_key] ?? $grouping->noneLabel,
                    explode(',', trim($result->ids, '{}')), (int) $result->room_nights, Money::format($result->revenue),
                    (int) $result->paid_nights, (int) $result->lead_days, (int) $result->lead_units);
            }
        }

        return $rows;
    }

    /** @param list<ReportRow> $rows */
    public function totals(array $rows): ReportTotals
    {
        $ids = [];
        $nights = $paid = $days = $units = 0;
        $revenue = BigDecimal::zero();

        foreach ($rows as $row) {
            assert($row instanceof BookingPerformanceRow);
            $ids += array_fill_keys($row->bookingIds, true);
            $revenue = $revenue->plus($row->revenue);
            $nights += $row->nights;
            $paid += $row->paidNights;
            $days += $row->leadDays;
            $units += $row->leadUnits;
        }

        return new ReportTotals([
            'group' => null,
            'bookings' => count($ids),
            'room_nights' => $nights,
            'revenue' => Money::format($revenue),
            'adr' => Money::perUnit($revenue, $paid),
            'lead_time' => $units === 0 ? null : (int) round($days / $units),
        ]);
    }
}
