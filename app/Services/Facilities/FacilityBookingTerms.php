<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Enums\Facilities\FacilityBookedBy;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Exceptions\ActionRefused;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Services\BusinessDates\PropertyBusinessDate;

final class FacilityBookingTerms
{
    public function __construct(private readonly FacilityAvailability $availability, private readonly PropertyBusinessDate $date) {}

    /** A hold (Tentative booking) only checks the facility's own size, never other bookings.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function prepare(Facility $facility, array $input, ?FacilityBooking $booking = null, bool $hold = false): array
    {
        $date = (string) ($input['booking_date'] ?? $booking?->booking_date->toDateString());
        $starts = substr((string) ($input['starts_at'] ?? $booking?->starts_at), 0, 5).':00';
        $ends = substr((string) ($input['ends_at'] ?? $booking?->ends_at), 0, 5).':00';
        $quantity = (int) ($input['quantity'] ?? $booking->quantity ?? 0);
        $private = (bool) ($input['private'] ?? $booking->private ?? false);
        $bookedBy = $booking?->booked_by ?? $facility->booked_by;
        $children = $bookedBy === FacilityBookedBy::Person ? (int) ($input['children'] ?? $booking->children ?? 0) : 0;
        if ($children > $quantity) {
            throw ActionRefused::because(__('Children cannot exceed the guest count.'), 'children_exceed_guests');
        }
        if (! $facility->active) {
            throw ActionRefused::because(__('This facility is unavailable. Pick another one.'), 'facility_inactive');
        }
        if ($date < $this->date->date($facility->property)->toDateString()) {
            throw ActionRefused::because(__('Choose the business date or a later date.'), 'facility_booking_past');
        }
        if ($ends <= $starts) {
            throw ActionRefused::because(__('End time must be after start time.'), 'facility_booking_times');
        }
        $this->assertSession($facility, $starts, $ends);
        $this->assertCapacity($facility, $date, $starts, $ends, $quantity, $private, $booking, $hold);
        $list = $private ? $facility->private_amount : $facility->chargeItem->default_amount;
        $amount = $booking?->included_in_package || $list === null ? null
            : ($input['unit_amount'] ?? ($booking !== null && $booking->private === $private ? $booking->unit_amount : $list));

        return [
            'booking_date' => $date, 'starts_at' => $starts, 'ends_at' => $ends,
            'quantity' => $quantity, 'children' => $children, 'private' => $private, 'unit_amount' => $amount,
            'booked_by' => $bookedBy, 'rate_basis' => $booking?->rate_basis ?? $facility->rate_basis,
            'notes' => array_key_exists('notes', $input) ? $input['notes'] : $booking?->notes,
        ];
    }

    private function assertSession(Facility $facility, string $starts, string $ends): void
    {
        $sessions = $facility->sessions;
        if ($sessions->isNotEmpty() && ! $sessions->contains(fn ($session): bool => $session->starts_at === $starts && $session->ends_at === $ends)) {
            throw ActionRefused::because(__('Pick one of the facility’s fixed sessions.'), 'facility_session_not_found');
        }
    }

    private function assertCapacity(Facility $facility, string $date, string $starts, string $ends, int $quantity, bool $private, ?FacilityBooking $booking, bool $hold): void
    {
        if ($private && $facility->private_amount === null) {
            throw ActionRefused::because(__('This facility does not offer private bookings.'), 'facility_private_not_offered');
        }
        $available = $hold || $booking?->status === FacilityBookingStatus::Tentative ? $facility->capacity
            : $this->availability->placesLeft($facility, $date, $starts, $ends, $booking?->id);
        if ($quantity < 1 || $quantity > $available || ($private && $available < $facility->capacity)) {
            throw ActionRefused::because(__('Not enough places at this time. Pick another session.'), 'facility_full');
        }
    }
}
