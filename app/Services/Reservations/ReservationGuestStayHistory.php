<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Guests\GuestStayData;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\TransactionCode;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use App\Services\Guests\Contracts\GuestStayHistory;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Only occupants who checked in stayed. Spend is the charge and adjustment lines of a stay (no tax, payments or opening
 * balance), credited to the unit's primary guest.
 */
final class ReservationGuestStayHistory implements GuestStayHistory
{
    public function stays(Guest $guest): array
    {
        $units = ReservationUnit::query()
            ->join('unit_guests', 'unit_guests.reservation_unit_id', '=', 'reservation_units.id')
            ->where('unit_guests.guest_id', $guest->id)
            ->where('reservation_units.property_id', $guest->property_id)
            ->whereIn('reservation_units.status', self::statuses())
            ->select('reservation_units.*', 'unit_guests.is_primary')
            ->orderByDesc('reservation_units.arrival_date')
            ->orderByDesc('reservation_units.id')
            ->with([
                'reservation.bookingSource',
                'reservation.company',
                'roomType',
                'dayUse.room',
                'nights' => static fn ($nights) => $nights->orderBy('date')->with('room', 'bed.room'),
            ])
            ->get();

        if ($units->isEmpty()) {
            return [];
        }

        $spend = $this->unitSpend($guest->property_id, array_values($units->pluck('reservation_id')->unique()->all()))
            ->pluck('amount', 'reservation_unit_id');

        return array_values($units->map(
            fn (ReservationUnit $unit): GuestStayData => $this->stay($unit, (string) ($spend[$unit->id] ?? '0')),
        )->all());
    }

    public function figures(Property $property): Builder
    {
        $checkedOut = UnitStatus::CheckedOut->value;
        $checkedIn = UnitStatus::CheckedIn->value;

        return DB::table('unit_guests')
            ->join('reservation_units as stay_units', 'stay_units.id', '=', 'unit_guests.reservation_unit_id')
            ->leftJoinSub($this->unitSpend($property->id), 'unit_spend', 'unit_spend.reservation_unit_id', '=', 'stay_units.id')
            ->where('stay_units.property_id', $property->id)
            ->whereIn('stay_units.status', self::statuses())
            ->groupBy('unit_guests.guest_id')
            ->select('unit_guests.guest_id')
            ->selectRaw('COUNT(*) AS stays')
            ->selectRaw('ROUND(COALESCE(SUM(unit_spend.amount) FILTER (WHERE unit_guests.is_primary), 0), 2) AS spend')
            ->selectRaw("MAX(stay_units.departure_date) FILTER (WHERE stay_units.status = '{$checkedOut}') AS last_visit")
            ->selectRaw('MAX(stay_units.departure_date) AS latest_departure')
            ->selectRaw("BOOL_OR(stay_units.status = '{$checkedIn}') AS in_house");
    }

    public function guestIdsWithSource(Property $property, int $bookingSourceId): Builder
    {
        return DB::table('unit_guests')
            ->join('reservation_units as source_units', 'source_units.id', '=', 'unit_guests.reservation_unit_id')
            ->join('reservations as source_reservations', 'source_reservations.id', '=', 'source_units.reservation_id')
            ->where('source_units.property_id', $property->id)
            ->whereIn('source_units.status', self::statuses())
            ->where('source_reservations.booking_source_id', $bookingSourceId)
            ->select('unit_guests.guest_id');
    }

    public function latestSources(Property $property, array $guestIds): array
    {
        if ($guestIds === []) {
            return [];
        }

        return DB::table('unit_guests')
            ->join('reservation_units as latest_units', 'latest_units.id', '=', 'unit_guests.reservation_unit_id')
            ->join('reservations as latest_reservations', 'latest_reservations.id', '=', 'latest_units.reservation_id')
            ->join('booking_sources', 'booking_sources.id', '=', 'latest_reservations.booking_source_id')
            ->leftJoin('companies', 'companies.id', '=', 'latest_reservations.company_id')
            ->where('latest_units.property_id', $property->id)
            ->whereIn('latest_units.status', self::statuses())
            ->whereIn('unit_guests.guest_id', $guestIds)
            ->selectRaw('DISTINCT ON (unit_guests.guest_id) unit_guests.guest_id, COALESCE(companies.name, booking_sources.name) AS source')
            ->orderBy('unit_guests.guest_id')
            ->orderByDesc('latest_units.arrival_date')
            ->orderByDesc('latest_units.id')
            ->pluck('source', 'guest_id')
            ->map(static fn (mixed $source): string => (string) $source)
            ->all();
    }

    public function sourceOptions(Property $property): array
    {
        // Deleted sources stay while a booking has them, because the filter finds old guests by them.
        return array_values(BookingSource::query()
            ->withTrashed()
            ->where('property_id', $property->id)
            ->where(static fn (EloquentBuilder $query) => $query->whereNull('deleted_at')->orWhereIn(
                'id',
                DB::table('reservations')->where('property_id', $property->id)->select('booking_source_id'),
            ))
            ->orderBy('name')
            ->get()
            ->map(static fn (BookingSource $source): array => ['value' => (string) $source->id, 'label' => $source->name])
            ->all());
    }

    private function stay(ReservationUnit $unit, string $spend): GuestStayData
    {
        $isPrimary = (bool) $unit->getAttribute('is_primary');
        $reservation = $unit->reservation;
        $dayUse = $unit->stay_type === StayType::DayUse;

        return new GuestStayData(
            unitId: $unit->id,
            reservationId: $unit->reservation_id,
            reference: $reservation->reference,
            arrivalDate: $unit->arrival_date->toDateString(),
            departureDate: $unit->departure_date->toDateString(),
            isDayUse: $dayUse,
            status: $unit->status->value,
            statusLabel: $unit->status->label(),
            isInHouse: $unit->status === UnitStatus::CheckedIn,
            isCheckedOut: $unit->status === UnitStatus::CheckedOut,
            room: $this->room($unit),
            source: $reservation->company->name ?? $reservation->bookingSource?->name,
            sourceKind: $reservation->company?->type->label() ?? __('Booking source'),
            nights: $dayUse ? 0 : (int) $unit->arrival_date->diffInDays($unit->departure_date),
            isPrimary: $isPrimary,
            spend: $isPrimary ? (string) BigDecimal::of($spend)->toScale(2) : null,
        );
    }

    /** The room of the last night with a room or bed, the day use room, or the room type name. */
    private function room(ReservationUnit $unit): string
    {
        $night = $unit->nights->last(static fn (UnitNight $night): bool => $night->room !== null || $night->bed !== null);

        return $night?->room->number
            ?? ($night?->bed !== null ? trim($night->bed->room->number.' · '.$night->bed->label) : null)
            ?? $unit->dayUse?->room->number
            ?? $unit->roomType->name;
    }

    /**
     * Spend per unit. A tax or discount child takes its parent's source; a unit night, add-on or unit source gives the
     * unit, then the folio's unit, then the reservation's first stay.
     *
     * @param  list<int>|null  $reservationIds
     */
    private function unitSpend(int $propertyId, ?array $reservationIds = null): Builder
    {
        $sourceType = 'CASE WHEN folio_lines.parent_line_id IS NULL THEN folio_lines.source_type ELSE parent_lines.source_type END';
        $sourceId = 'CASE WHEN folio_lines.parent_line_id IS NULL THEN folio_lines.source_id ELSE parent_lines.source_id END';

        $lines = DB::table('folio_lines')
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->leftJoin('folio_lines as parent_lines', 'parent_lines.id', '=', 'folio_lines.parent_line_id')
            ->leftJoin('unit_nights as source_nights', static fn ($join) => $join
                ->whereRaw("{$sourceType} = ?", [(new UnitNight)->getMorphClass()])
                ->whereRaw("source_nights.id = {$sourceId}"))
            ->leftJoin('unit_add_ons as source_add_ons', static fn ($join) => $join
                ->whereRaw("{$sourceType} = ?", [(new UnitAddOn)->getMorphClass()])
                ->whereRaw("source_add_ons.id = {$sourceId}"))
            ->where('folios.property_id', $propertyId)
            ->when($reservationIds !== null, static fn (Builder $query) => $query->whereIn('folios.reservation_id', $reservationIds))
            ->whereIn('folio_lines.kind', [TransactionKind::Charge->value, TransactionKind::Adjustment->value])
            ->whereNotIn('folio_lines.transaction_code_id', TransactionCode::query()
                ->where('property_id', $propertyId)
                ->where('system_key', SystemTransactionCode::OpeningBalance->value)
                ->select('id'))
            ->selectRaw(
                "COALESCE(CASE WHEN {$sourceType} = ? THEN {$sourceId} END, source_nights.reservation_unit_id, source_add_ons.reservation_unit_id, folios.reservation_unit_id, "
                .'(SELECT MIN(first_stays.id) FROM reservation_units AS first_stays WHERE first_stays.reservation_id = folios.reservation_id AND first_stays.status IN (?, ?))) AS reservation_unit_id, folio_lines.amount',
                [(new ReservationUnit)->getMorphClass(), ...self::statuses()],
            );

        return DB::query()
            ->fromSub($lines, 'line_units')
            ->join('reservation_units as spend_units', 'spend_units.id', '=', 'line_units.reservation_unit_id')
            ->whereIn('spend_units.status', self::statuses())
            ->groupBy('line_units.reservation_unit_id')
            ->select('line_units.reservation_unit_id')
            ->selectRaw('SUM(line_units.amount) AS amount');
    }

    /** @return list<string> */
    private static function statuses(): array
    {
        return [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value];
    }
}
