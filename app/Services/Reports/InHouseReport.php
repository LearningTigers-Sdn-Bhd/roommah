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
 * The reservation units that stay on one date: the Staying rule of `UnitRules`, so the arrival day counts and the
 * departure day does not, and a day use counts on its date. Only Checked in and Checked out units count. The room is
 * the room or bed of that date. The total row counts each reservation once.
 */
final class InHouseReport extends StreamingReport
{
    public function __construct(
        private UnitReportRows $unitRows,
        private UnitRoomLabels $roomLabels,
        private UnitRules $unitRules,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::InHouse;
    }

    public function label(): string
    {
        return __('In-house');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::FrontDesk;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Portrait;
    }

    public function maxRangeDays(): ?int
    {
        return null;
    }

    public function defaultSort(): string
    {
        return 'unit';
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            UnitColumns::reservation(),
            UnitColumns::guest(),
            UnitColumns::unit(),
            UnitColumns::arrival(),
            UnitColumns::arrivalTime(false),
            UnitColumns::departure(),
            UnitColumns::departureTime(false),
            UnitColumns::guests(),
            UnitColumns::adults(),
            UnitColumns::children(),
            UnitColumns::company(true),
            UnitColumns::dietaryRemarks(),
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
            $this->unitRules->staying($property, $filters->from, $filters->from)
                ->orderBy('reservation_units.id'),
            $rowKeys,
            fn (array $unitIds): array => $this->roomLabels->forUnitsOn($unitIds, $filters->from),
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
            'reservation' => null, 'guest' => null, 'unit' => null,
            'arrival' => null, 'arrival_time' => null,
            'departure' => null, 'departure_time' => null,
            'guests' => null,
            'adults' => $figures['adults'], 'children' => $figures['children'],
            'company' => null, 'dietary_remarks' => null, 'status' => null,
            'total' => $figures['total'], 'paid' => $figures['paid'],
            'billed' => $figures['billed'], 'balance' => $figures['balance'],
        ]);
    }
}
