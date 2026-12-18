<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Data\Facilities\FacilityData;
use App\Data\Facilities\FacilitySessionData;
use App\Enums\Folio\FolioStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Services\BusinessDates\PropertyBusinessDate;
use Brick\Math\BigDecimal;

final class ReservationFacilities
{
    public function __construct(private readonly PropertyBusinessDate $date) {}

    /** @return array<string, mixed> */
    public function calendarOptions(Property $property, string $reference): array
    {
        $reservation = Reservation::query()->where('property_id', $property->id)->where('reference', $reference)->firstOrFail();

        return $this->options($reservation);
    }

    /** @return array<string, mixed> */
    public function page(Reservation $reservation): array
    {
        $property = $reservation->property;
        $bookings = FacilityBooking::query()->where('property_id', $property->id)->where('reservation_id', $reservation->id)
            ->with('facility')->orderBy('booking_date')->orderBy('starts_at')->orderBy('id')->get();
        $keys = $bookings->map(fn (FacilityBooking $booking): string => 'facility:'.$booking->id);
        $posted = FolioLine::query()->where('property_id', $property->id)->whereIn('idempotency_key', $keys)->pluck('id', 'idempotency_key');

        return [
            ...$this->options($reservation),
            'bookings' => $bookings->map(fn (FacilityBooking $booking): array => [
                ...$this->row($booking, $posted->has('facility:'.$booking->id)),
                'bookedBy' => $booking->booked_by->value, 'tour' => $booking->tour_rate_plan_id !== null,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function options(Reservation $reservation): array
    {
        $property = $reservation->property;
        $catalogue = Facility::query()->where('property_id', $property->id)->where('active', true)
            ->with(['chargeItem.transactionCode', 'chargeItem.taxes',
                'sessions' => fn ($query) => $query->where('property_id', $property->id)->ordered(),
            ])->ordered()->get();

        return [
            'reservationId' => $reservation->id,
            'reference' => $reservation->reference,
            'units' => $this->units($reservation),
            'today' => $this->date->date($property)->toDateString(),
            'facilities' => $catalogue->map(FacilityData::fromModel(...))->all(),
            'sessions' => $catalogue->mapWithKeys(fn (Facility $facility): array => [
                $facility->id => $facility->sessions->map(FacilitySessionData::fromModel(...))->all(),
            ])->all(),
            'folios' => Folio::query()->where('property_id', $property->id)->where('reservation_id', $reservation->id)
                ->where('status', FolioStatus::Open)->orderBy('id')->get(['id', 'type', 'number', 'reservation_unit_id']),
        ];
    }

    /** @return list<array{id: int, roomType: string, arrival: string, departure: string}> */
    private function units(Reservation $reservation): array
    {
        return array_values($reservation->units()->where('property_id', $reservation->property_id)
            ->whereIn('status', UnitStatus::holdingInventory())->orderBy('id')
            ->with(['roomType' => fn ($query) => $query->where('property_id', $reservation->property_id)->select('id', 'name')])
            ->get(['id', 'room_type_id', 'arrival_date', 'departure_date'])
            ->map(fn (ReservationUnit $unit): array => [
                'id' => $unit->id, 'roomType' => $unit->roomType->name,
                'arrival' => $unit->arrival_date->toDateString(), 'departure' => $unit->departure_date->toDateString(),
            ])->all());
    }

    /** @return array<string, mixed> */
    public function row(FacilityBooking $booking, bool $posted): array
    {
        $quantity = $booking->tour_rate_plan_id !== null ? 1 : $booking->rate_basis->quantity(
            $booking->starts_at, $booking->ends_at, $booking->quantity, $booking->booked_by, $booking->private,
        );

        return [
            'id' => $booking->id, 'facilityId' => $booking->facility_id, 'facilityName' => $booking->facility->name,
            'folioId' => $booking->folio_id, 'unitId' => $booking->reservation_unit_id,
            'date' => $booking->booking_date->toDateString(), 'startsAt' => substr($booking->starts_at, 0, 5), 'endsAt' => substr($booking->ends_at, 0, 5),
            'quantity' => $booking->quantity, 'children' => $booking->children, 'private' => $booking->private, 'status' => $booking->status->value,
            'unitAmount' => $booking->unit_amount, 'amount' => $booking->unit_amount === null ? null : (string) BigDecimal::of($booking->unit_amount)->multipliedBy($quantity),
            'posted' => $posted, 'includedInPackage' => $booking->included_in_package, 'notes' => $booking->notes,
        ];
    }
}
