<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Enums\Facilities\FacilityKind;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;

final class FacilityTimelineDay
{
    public function __construct(private ActivityCalendar $calendar, private FacilityTimeline $timeline) {}

    /** @return array<string, mixed> */
    public function for(Facility $facility, string $date, bool $canViewGuests): array
    {
        $propertyId = $facility->property_id;
        $query = FacilityBooking::query()->where('property_id', $propertyId)->where('facility_id', $facility->id)
            ->where('booking_date', $date)->live()->orderBy('starts_at')->orderBy('ends_at')->orderBy('id')
            ->with([
                'reservation' => fn ($relation) => $relation->where('property_id', $propertyId)->select('id', 'reference', 'booker_guest_id'),
                'unit' => fn ($relation) => $relation->where('property_id', $propertyId)->select('id', 'arrival_date', 'departure_date', 'status'),
                'event' => fn ($relation) => $relation->where('property_id', $propertyId)->select('id', 'number', 'name'),
            ]);
        if ($canViewGuests) {
            $query->with(['reservation.booker' => fn ($relation) => $relation->where('property_id', $propertyId)->select('id', 'full_name', 'phone')]);
        }
        $bookings = $query->get([
            'id', 'reservation_id', 'event_id', 'reservation_unit_id', 'starts_at', 'ends_at', 'quantity', 'children',
            'private', 'included_in_package', 'status', ...($canViewGuests ? ['notes'] : []),
        ]);
        $rowsByTime = [];
        foreach ($bookings as $booking) {
            $row = $this->bookingRow($booking, $canViewGuests);
            $rowsByTime[$row['startsAt'].'|'.$row['endsAt']][] = $row;
        }

        $slots = $facility->kind === FacilityKind::Activity
            ? array_map(fn ($slot): array => ['slot' => $slot, 'bookings' => $rowsByTime[$slot->startsAt.'|'.$slot->endsAt] ?? []], $this->calendar->forDay($facility, $date, $bookings))
            : [['slot' => null, 'bookings' => array_merge(...array_values($rowsByTime))]];

        return ['facility' => $this->timeline->row($facility), 'date' => $date, 'slots' => $slots];
    }

    /** @return array<string, int|string|bool|null> */
    private function bookingRow(FacilityBooking $booking, bool $canViewGuests): array
    {
        $guest = $canViewGuests ? $booking->reservation?->booker : null;

        return [
            'id' => $booking->id,
            'reservationId' => $booking->reservation?->id,
            'reference' => $booking->reservation?->reference ?? $booking->event?->number,
            'eventId' => $booking->event?->id,
            'eventName' => $booking->event?->name,
            'guestName' => $guest?->full_name,
            'phone' => $guest?->phone,
            'startsAt' => substr($booking->starts_at, 0, 5),
            'endsAt' => substr($booking->ends_at, 0, 5),
            'quantity' => $booking->quantity,
            'children' => $booking->children,
            'private' => $booking->private,
            'includedInPackage' => $booking->included_in_package,
            'status' => $booking->status->value,
            'stayFrom' => $booking->unit?->arrival_date->toDateString(),
            'stayTo' => $booking->unit?->departure_date->toDateString(),
            'unitStatus' => $booking->unit?->status->value,
            'notes' => $canViewGuests ? $booking->notes : null,
        ];
    }
}
