<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Data\Reports\UnitStayRow;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;
use App\Services\Reservations\UnitRules;

/**
 * The reservation units that arrive in the date range, by arrival date and time: the Arriving rule of `UnitRules`. A
 * unit that is cancelled, a no-show or already gone is left out, because nobody arrives. Total, Paid, Billed and
 * Balance are the figures of the whole reservation, so a booking of three units shows them on three rows and the total
 * row counts each reservation once.
 */
final class ArrivalsReport extends StreamingReport
{
    public function __construct(
        private UnitReportRows $unitRows,
        private UnitRoomLabels $roomLabels,
        private UnitRules $unitRules,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::Arrivals;
    }

    public function label(): string
    {
        return __('Arrivals');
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
        return 'arrival';
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            UnitColumns::reservation(),
            UnitColumns::guest(),
            UnitColumns::phone(),
            UnitColumns::arrival(),
            UnitColumns::arrivalTime(),
            UnitColumns::departure(),
            UnitColumns::departureTime(false),
            UnitColumns::nights(),
            UnitColumns::unit(),
            UnitColumns::roomType(),
            UnitColumns::room(),
            UnitColumns::guests(),
            UnitColumns::adults(),
            UnitColumns::children(),
            UnitColumns::company(),
            UnitColumns::status(),
            UnitColumns::total(),
            UnitColumns::paid(),
            UnitColumns::billed(),
            UnitColumns::balance(),
            UnitColumns::rate(),
            UnitColumns::ratePlan(),
            UnitColumns::source(),
            UnitColumns::marketSegment(),
            UnitColumns::salesPerson(),
            UnitColumns::bookedBy(),
            UnitColumns::housekeepingRemarks(),
            UnitColumns::dietaryRemarks(),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return iterable<ReportRow>
     */
    public function streamRows(Property $property, ReportFilters $filters, ?array $rowKeys = null): iterable
    {
        $timeZone = (string) ($property->loadMissing('settings')->settings->time_zone ?? config('app.timezone'));

        return $this->unitRows->rows(
            $this->unitRules->arriving($property, $filters->from, $filters->to)
                ->orderBy('reservation_units.arrival_date')
                ->orderBy('reservation_units.arrival_time')
                ->orderBy('reservation_units.id'),
            $rowKeys,
            fn (array $unitIds): array => $this->roomLabels->forUnits($unitIds, UnitRoomLabels::FIRST),
            static fn ($unit, ?string $room, array $money): UnitStayRow => UnitStayRow::fromModel($unit, $room, $money, $timeZone),
        );
    }

    /**
     * @param  iterable<ReportRow>  $rows
     */
    public function totals(iterable $rows): ReportTotals
    {
        $figures = $this->unitRows->totalFigures($rows);

        return new ReportTotals([
            'reservation' => null,
            'guest' => null,
            'phone' => null,
            'arrival' => null,
            'arrival_time' => null,
            'departure' => null,
            'departure_time' => null,
            'nights' => $figures['nights'],
            'unit' => null,
            'room_type' => null,
            'room' => null,
            'guests' => null,
            'adults' => $figures['adults'],
            'children' => $figures['children'],
            'company' => null,
            'status' => null,
            'total' => $figures['total'],
            'paid' => $figures['paid'],
            'billed' => $figures['billed'],
            'balance' => $figures['balance'],
            'rate' => null,
            'rate_plan' => null,
            'source' => null,
            'market_segment' => null,
            'sales_person' => null,
            'booked_by' => null,
            'housekeeping_remarks' => null,
            'dietary_remarks' => null,
        ]);
    }
}
