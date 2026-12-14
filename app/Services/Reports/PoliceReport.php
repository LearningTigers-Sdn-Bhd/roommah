<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\User;
use App\Services\Guests\CountryOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The guest register for the police: one row for each guest attached to a unit that stayed in the range, or one row for
 * the booker when the unit has none. Checked in and Checked out units only. Country names, not codes. The ID number is
 * masked unless the user has `guests.view-documents`, and the report needs that permission to open at all.
 */
final class PoliceReport extends AbstractReport implements ShowsIdentityNumbers
{
    public function __construct(
        private StayUnits $stays,
        private GuestIdentities $identities,
        private UnitRoomLabels $roomLabels,
        private CountryOptions $countries,
        private Request $request,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::PoliceReport;
    }

    public function label(): string
    {
        return __('Police report');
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
        return 'room';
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
            new ReportColumn('guest', __('Guest'), ColumnAlign::Left),
            new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left),
            new ReportColumn('room', __('Room'), ColumnAlign::Left),
            new ReportColumn('nationality', __('Nationality'), ColumnAlign::Left),
            new ReportColumn('gender', __('Gender'), ColumnAlign::Left),
            new ReportColumn('date_of_birth', __('Date of birth'), ColumnAlign::Left),
            new ReportColumn('identity', __('ID'), ColumnAlign::Left),
            new ReportColumn('id_type', __('ID type'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('id_number', __('ID number'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('address', __('Address'), ColumnAlign::Left),
            new ReportColumn('phone', __('Phone'), ColumnAlign::Left),
            new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left),
            new ReportColumn('departure', __('Departure'), ColumnAlign::Left),
            new ReportColumn('status', __('Status'), ColumnAlign::Left),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  `{unit id}:{guest id}`.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $unitIds = $rowKeys === null
            ? null
            : array_values(array_unique(array_map(static fn (int|string $key): int => (int) explode(':', (string) $key)[0], $rowKeys)));
        $units = $this->stays->between($property, $filters, $unitIds);
        $pairs = [];

        foreach ($units as $unit) {
            foreach ($this->guestsOf($unit) as $guest) {
                $key = $unit->id.':'.$guest->id;

                if ($rowKeys === null || in_array($key, array_map('strval', $rowKeys), true)) {
                    $pairs[$key] = [$unit, $guest];
                }
            }
        }

        if ($pairs === []) {
            return [];
        }

        $rooms = $this->roomLabels->forUnits(array_values(array_unique(array_map(static fn (array $pair): int => $pair[0]->id, $pairs))));
        $full = $this->canSeeFullNumbers();
        $identities = $this->identities->partsForGuests(array_values(array_map(static fn (array $pair): int => $pair[1]->id, $pairs)), $full);
        $timeZone = (string) ($property->loadMissing('settings')->settings->time_zone ?? config('app.timezone'));
        $rows = [];

        foreach ($pairs as $key => [$unit, $guest]) {
            $parts = $identities[$guest->id] ?? null;
            $cells = [
                'guest' => $guest->full_name,
                'reservation' => $unit->reservation->reference,
                'room' => (string) ($rooms[$unit->id] ?? ''),
                'nationality' => (string) ($this->countries->name($guest->nationality_code) ?? ''),
                'gender' => (string) ($guest->gender?->label() ?? ''),
                'date_of_birth' => $guest->date_of_birth?->format('j M Y') ?? '',
                'identity' => GuestIdentities::text($parts),
                'id_type' => $parts['type'] ?? '',
                'id_number' => $parts['number'] ?? '',
                'address' => $this->address($guest),
                'phone' => (string) ($guest->phone ?? ''),
                'arrival' => $unit->arrival_date->format('j M Y'),
                'departure' => $unit->departure_date->format('j M Y'),
                'status' => $unit->status->label(),
            ];
            $rows[] = new ArrayReportRow($key, $cells, [
                ...$cells,
                'date_of_birth' => $guest->date_of_birth?->toDateString() ?? '',
                'arrival' => $unit->arrival_date->toDateString(),
                'departure' => $unit->departure_date->toDateString(),
            ]);
        }

        usort($rows, static fn (ReportRow $a, ReportRow $b): int => [$a->values()['room'], $a->key] <=> [$b->values()['room'], $b->key]);

        return $rows;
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
     * @return Collection<int, Guest>
     */
    private function guestsOf(ReservationUnit $unit): Collection
    {
        $guests = $unit->guests->sortBy('id')->map(static fn (UnitGuest $attached): Guest => $attached->guest)->values();

        return $guests->isEmpty() ? collect([$unit->reservation->booker]) : $guests;
    }

    private function address(Guest $guest): string
    {
        return collect([
            $guest->address_line1,
            $guest->address_line2,
            trim(($guest->postal_code ?? '').' '.($guest->city ?? '')),
            $guest->state,
            $this->countries->name($guest->country_code),
        ])->filter(static fn (?string $part): bool => filled($part))->implode(', ');
    }

    private function canSeeFullNumbers(): bool
    {
        return $this->actor() instanceof User && $this->identities->canSeeFullNumbers($this->actor());
    }

    private function actor(): ?User
    {
        $user = $this->request->user();

        return $user instanceof User ? $user : null;
    }
}
