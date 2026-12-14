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
 * The reservation units that depart in the date range, by departure date and time: the Departing rule of `UnitRules`.
 * Room type / room shows the room or bed of the last night. Same money rule as Arrivals.
 */
final class DeparturesReport extends StreamingReport
{
    public function __construct(
        private UnitReportRows $unitRows,
        private UnitRoomLabels $roomLabels,
        private UnitRules $unitRules,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::Departures;
    }

    public function label(): string
    {
        return __('Departures');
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
        return 'departure';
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
            UnitColumns::departure(),
            UnitColumns::departureTime(),
            UnitColumns::nights(),
            UnitColumns::unit(),
            UnitColumns::roomType(),
            UnitColumns::room(),
            UnitColumns::guests(false),
            UnitColumns::adults(),
            UnitColumns::children(),
            UnitColumns::company(),
            UnitColumns::status(),
            UnitColumns::total(),
            UnitColumns::paid(),
            UnitColumns::billed(),
            UnitColumns::balance(),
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
            $this->unitRules->departing($property, $filters->from, $filters->to)
                ->orderBy('reservation_units.departure_date')
                ->orderBy('reservation_units.departure_time')
                ->orderBy('reservation_units.id'),
            $rowKeys,
            fn (array $unitIds): array => $this->roomLabels->forUnits($unitIds, UnitRoomLabels::LAST),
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
            'reservation' => null, 'guest' => null, 'phone' => null,
            'departure' => null, 'departure_time' => null,
            'nights' => $figures['nights'],
            'unit' => null, 'room_type' => null, 'room' => null, 'guests' => null,
            'adults' => $figures['adults'], 'children' => $figures['children'],
            'company' => null, 'status' => null,
            'total' => $figures['total'], 'paid' => $figures['paid'],
            'billed' => $figures['billed'], 'balance' => $figures['balance'],
        ]);
    }
}
