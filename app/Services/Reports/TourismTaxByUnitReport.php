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
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Services\Guests\CountryOptions;
use App\Services\Reservations\UnitNationality;
use Brick\Math\BigDecimal;

/**
 * Tourism tax by unit: the tax posted for each foreign unit in the range, one row per unit, with the nationality, the
 * nights and the amount. It reconciles with the Non-national guests report, because both read `TourismTaxByUnit`, and a
 * reversal reduces the unit it belongs to.
 */
final class TourismTaxByUnitReport extends AbstractReport implements HasTotals
{
    public function __construct(
        private StayUnits $stays,
        private UnitNationality $unitNationality,
        private TourismTaxByUnit $tourismTax,
        private UnitRoomLabels $roomLabels,
        private CountryOptions $countries,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::TourismTaxByUnit;
    }

    public function label(): string
    {
        return __('Tourism tax by unit');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Legal;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function maxRangeDays(): int
    {
        return 31;
    }

    public function defaultSort(): string
    {
        return 'tourism_tax';
    }

    public function needsDocumentPermission(): bool
    {
        return true;
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left),
            new ReportColumn('guest', __('Guest'), ColumnAlign::Left),
            new ReportColumn('nationality', __('Nationality'), ColumnAlign::Left),
            new ReportColumn('room', __('Room'), ColumnAlign::Left),
            new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left),
            new ReportColumn('departure', __('Departure'), ColumnAlign::Left),
            new ReportColumn('nights', __('Nights'), ColumnAlign::Right),
            new ReportColumn('adults', __('Adults'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('children', __('Children'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('tourism_tax', __('Tourism tax'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $units = $this->stays->between($property, $filters, $rowKeys === null ? null : array_map(intval(...), $rowKeys));
        $nationalities = $this->unitNationality->forUnits($units);
        $reservationIds = array_values(array_map(intval(...), $units->pluck('reservation_id')->unique()->all()));
        $taxes = $this->tourismTax->forRange($property, $filters, $reservationIds);
        $rooms = $this->roomLabels->forUnits(array_values(array_map(intval(...), $units->pluck('id')->all())));
        $rows = [];

        foreach ($units as $unit) {
            $amount = $taxes[$unit->id] ?? '0.00';

            if ($amount === '0.00') {
                continue;
            }

            $guest = self::guestOf($unit);
            $cells = [
                'reservation' => $unit->reservation->reference,
                'guest' => $guest->full_name,
                'nationality' => (string) ($this->countries->name($nationalities[$unit->id] ?? null) ?? ''),
                'room' => (string) ($rooms[$unit->id] ?? ''),
                'arrival' => $unit->arrival_date->format('j M Y'),
                'departure' => $unit->departure_date->format('j M Y'),
                'nights' => (string) $this->stays->nightsInRange($unit, $filters),
                'adults' => (string) $unit->adults,
                'children' => (string) $unit->children,
                'tourism_tax' => Money::display($amount),
            ];
            $rows[] = new ArrayReportRow($unit->id, $cells, [
                ...$cells,
                'arrival' => $unit->arrival_date->toDateString(),
                'departure' => $unit->departure_date->toDateString(),
                'nights' => $this->stays->nightsInRange($unit, $filters),
                'adults' => $unit->adults,
                'children' => $unit->children,
                'tourism_tax' => (float) $amount,
            ]);
        }

        return $rows;
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $amount = array_reduce(
            $rows,
            static fn (BigDecimal $sum, ReportRow $row): BigDecimal => $sum->plus((string) $row->values()['tourism_tax']),
            BigDecimal::zero(),
        );

        return new ReportTotals([
            'reservation' => null,
            'guest' => null,
            'nationality' => null,
            'room' => null,
            'arrival' => null,
            'departure' => null,
            'nights' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['nights'], $rows)),
            'adults' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['adults'], $rows)),
            'children' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['children'], $rows)),
            'tourism_tax' => Money::format($amount),
        ]);
    }

    private static function guestOf(ReservationUnit $unit): Guest
    {
        $primary = $unit->guests->firstWhere('is_primary', true);

        return $primary->guest ?? $unit->reservation->booker;
    }
}
