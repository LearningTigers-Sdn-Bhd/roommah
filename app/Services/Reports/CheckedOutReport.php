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
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use Illuminate\Database\Eloquent\Builder;

/**
 * The units that checked out in the date range, by departure date, with their balance. An early check-out moves the
 * departure date to the day the guest left, so the departure date is the check-out day. Default sort: balance, highest
 * first, so unpaid stays come to the top.
 */
final class CheckedOutReport extends AbstractReport implements HasTotals
{
    public function __construct(
        private UnitReportRows $unitRows,
        private UnitRoomLabels $roomLabels,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::CheckedOut;
    }

    public function label(): string
    {
        return __('Checked out');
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
        return '-balance';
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
            UnitColumns::checkedOutAt(),
            UnitColumns::nights(),
            UnitColumns::unit(),
            UnitColumns::roomType(),
            UnitColumns::room(),
            UnitColumns::guests(false),
            UnitColumns::adults(),
            UnitColumns::children(),
            UnitColumns::company(),
            UnitColumns::total(),
            UnitColumns::paid(),
            UnitColumns::billed(),
            UnitColumns::balance(),
        ];
    }

    /**
     * @return Builder<ReservationUnit>
     */
    private function query(Property $property, ReportFilters $filters): Builder
    {
        return ReservationUnit::query()
            ->where('reservation_units.property_id', $property->id)
            ->whereBetween('reservation_units.departure_date', [$filters->from, $filters->to])
            ->where('reservation_units.status', UnitStatus::CheckedOut->value);
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $timeZone = (string) ($property->loadMissing('settings')->settings->time_zone ?? config('app.timezone'));

        return $this->unitRows->rows(
            $this->query($property, $filters)
                ->orderBy('reservation_units.departure_date')
                ->orderBy('reservation_units.id'),
            $rowKeys,
            fn (array $unitIds): array => $this->roomLabels->forUnits($unitIds, UnitRoomLabels::LAST),
            static fn ($unit, ?string $room, array $money): UnitStayRow => UnitStayRow::fromModel($unit, $room, $money, $timeZone),
        );
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $figures = $this->unitRows->totalFigures($rows);

        return new ReportTotals([
            'reservation' => null, 'guest' => null, 'phone' => null,
            'departure' => null, 'checked_out_at' => null,
            'nights' => $figures['nights'],
            'unit' => null, 'room_type' => null, 'room' => null, 'guests' => null,
            'adults' => $figures['adults'], 'children' => $figures['children'],
            'company' => null,
            'total' => $figures['total'], 'paid' => $figures['paid'],
            'billed' => $figures['billed'], 'balance' => $figures['balance'],
        ]);
    }
}
