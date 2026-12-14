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
use App\Enums\Reservations\TaxWaiverReason;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\User;
use App\Services\Guests\CountryOptions;
use App\Services\Reservations\UnitNationality;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;

/**
 * The units with a foreign nationality that stayed in the range, and the tourism tax posted for them in the range, with
 * who collected a waived tax. A unit is foreign when its nationality (its primary guest, else the booker) is set and is
 * not the property's country, the rule the tax calculator uses. The nationality shows as a country name. The note
 * counts the units in the range with no nationality at all, because their tourism tax may be missing.
 */
final class NonNationalGuestsReport extends AbstractReport implements HasNote, HasTotals, ShowsIdentityNumbers
{
    public function __construct(
        private StayUnits $stays,
        private UnitNationality $unitNationality,
        private GuestIdentities $identities,
        private TourismTaxByUnit $tourismTax,
        private UnitRoomLabels $roomLabels,
        private CountryOptions $countries,
        private Request $request,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::NonNationalGuests;
    }

    public function label(): string
    {
        return __('Non-national guests');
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
        return 'arrival';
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
            new ReportColumn('identity', __('ID'), ColumnAlign::Left),
            new ReportColumn('id_type', __('ID type'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('id_number', __('ID number'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('room', __('Room'), ColumnAlign::Left),
            new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left),
            new ReportColumn('arrival_time', __('Arrival time'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('departure', __('Departure'), ColumnAlign::Left),
            new ReportColumn('departure_time', __('Departure time'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('nights', __('Nights'), ColumnAlign::Right),
            new ReportColumn('guests', __('Adults / children'), ColumnAlign::Right),
            new ReportColumn('adults', __('Adults'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('children', __('Children'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('tourism_tax', __('Tourism tax'), ColumnAlign::Right, money: true),
            new ReportColumn('paid_elsewhere', __('Paid elsewhere'), ColumnAlign::Left),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  Reservation unit ids.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $units = $this->stays->between($property, $filters, $rowKeys === null ? null : array_map(intval(...), $rowKeys));
        $nationalities = $this->unitNationality->forUnits($units);
        $foreign = $units->filter(static fn (ReservationUnit $unit): bool => UnitNationality::isForeign($nationalities[$unit->id] ?? null, $property->country_code))->values();

        if ($foreign->isEmpty()) {
            return [];
        }

        $reservationIds = array_values(array_map(intval(...), $foreign->pluck('reservation_id')->unique()->all()));
        $taxes = $this->tourismTax->forRange($property, $filters, $reservationIds);
        $rooms = $this->roomLabels->forUnits(array_values(array_map(intval(...), $foreign->pluck('id')->all())));
        $guests = $foreign->mapWithKeys(static fn (ReservationUnit $unit): array => [$unit->id => self::guestOf($unit)]);
        $paidElsewhere = $this->paidElsewhere(array_values(array_map(intval(...), $foreign->pluck('id')->all())));
        $full = $this->canSeeFullNumbers();
        $identities = $this->identities->partsForGuests(array_values(array_map(static fn (Guest $guest): int => $guest->id, $guests->all())), $full);
        $rows = [];

        foreach ($foreign as $unit) {
            $guest = $guests[$unit->id];
            $parts = $identities[$guest->id] ?? null;
            $cells = [
                'reservation' => $unit->reservation->reference,
                'guest' => $guest->full_name,
                'nationality' => (string) ($this->countries->name($nationalities[$unit->id]) ?? ''),
                'identity' => GuestIdentities::text($parts),
                'id_type' => $parts['type'] ?? '',
                'id_number' => $parts['number'] ?? '',
                'room' => (string) ($rooms[$unit->id] ?? ''),
                'arrival' => $unit->arrival_date->format('j M Y'),
                'arrival_time' => substr($unit->arrival_time, 0, 5),
                'departure' => $unit->departure_date->format('j M Y'),
                'departure_time' => substr($unit->departure_time, 0, 5),
                'nights' => (string) $this->stays->nightsInRange($unit, $filters),
                'guests' => "{$unit->adults} / {$unit->children}",
                'adults' => (string) $unit->adults,
                'children' => (string) $unit->children,
                'tourism_tax' => Money::display($taxes[$unit->id] ?? '0.00'),
                'paid_elsewhere' => $paidElsewhere[$unit->id] ?? '',
            ];
            $rows[] = new ArrayReportRow($unit->id, $cells, [
                ...$cells,
                'arrival' => $unit->arrival_date->toDateString(),
                'departure' => $unit->departure_date->toDateString(),
                'nights' => $this->stays->nightsInRange($unit, $filters),
                'adults' => $unit->adults,
                'children' => $unit->children,
                'tourism_tax' => (float) ($taxes[$unit->id] ?? '0.00'),
            ]);
        }

        return $rows;
    }

    public function note(Property $property, ReportFilters $filters): ?string
    {
        $units = $this->stays->between($property, $filters);
        $missing = collect($this->unitNationality->forUnits($units))->filter(static fn (?string $code): bool => blank($code))->count();

        return match (true) {
            $missing === 0 => null,
            $missing === 1 => (string) __('1 unit has no nationality. Its tourism tax may be missing.'),
            default => (string) __(':count units have no nationality. Their tourism tax may be missing.', ['count' => $missing]),
        };
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $sum = static fn (string $key): string => Money::format(array_reduce(
            $rows,
            static fn (BigDecimal $sum, ReportRow $row): BigDecimal => $sum->plus((string) $row->values()[$key]),
            BigDecimal::zero(),
        ));

        return new ReportTotals([
            'reservation' => null,
            'guest' => null,
            'nationality' => null,
            'identity' => null,
            'id_type' => null,
            'id_number' => null,
            'room' => null,
            'arrival' => null,
            'arrival_time' => null,
            'departure' => null,
            'departure_time' => null,
            'nights' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['nights'], $rows)),
            'guests' => null,
            'adults' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['adults'], $rows)),
            'children' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['children'], $rows)),
            'tourism_tax' => $sum('tourism_tax'),
            'paid_elsewhere' => null,
        ]);
    }

    /**
     * The guest column keys that hold an identity number.
     *
     * @return list<string>
     */
    public function identityColumns(): array
    {
        return ['identity', 'id_number'];
    }

    /**
     * Whether this export carries a full number: the user may see them and at least one row has one.
     *
     * @param  list<ReportRow>  $rows
     */
    public function exportHasIdentityNumbers(Property $property, ReportKey $key, ReportFilters $filters, array $rows): bool
    {
        if (! $this->canSeeFullNumbers()) {
            return false;
        }

        foreach ($rows as $row) {
            $values = $row->values();

            foreach ($this->identityColumns() as $column) {
                if (($values[$column] ?? '') !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Who collected each unit's waived foreign-guest taxes and the reference, by unit id.
     *
     * @param  list<int>  $unitIds
     * @return array<int, string>
     */
    private function paidElsewhere(array $unitIds): array
    {
        return ReservationUnitTaxWaiver::query()
            ->whereIn('reservation_unit_id', $unitIds)
            ->whereHas('tax', static fn ($taxes) => $taxes->where('foreign_guests_only', true))
            ->orderBy('tax_id')
            ->get()
            ->groupBy('reservation_unit_id')
            ->map(static fn ($waivers): string => $waivers->map(static fn (ReservationUnitTaxWaiver $waiver): string => ($waiver->reason === TaxWaiverReason::PaidElsewhere ? $waiver->paid_to : (string) __('Guest receipt')).' · '.$waiver->reference)->unique()->implode('; '))
            ->all();
    }

    private static function guestOf(ReservationUnit $unit): Guest
    {
        $primary = $unit->guests->firstWhere('is_primary', true);

        return $primary->guest ?? $unit->reservation->booker;
    }

    private function canSeeFullNumbers(): bool
    {
        $user = $this->request->user();

        return $user instanceof User && $this->identities->canSeeFullNumbers($user);
    }
}
