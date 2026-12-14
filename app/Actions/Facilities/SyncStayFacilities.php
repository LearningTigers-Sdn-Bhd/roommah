<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Features\Facilities;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Facilities\FacilityAvailability;
use App\Services\Reservations\Contracts\StayExtraSync;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Pennant\Feature;

final class SyncStayFacilities implements StayExtraSync
{
    public function __construct(private readonly CancelFacilityBooking $cancel, private readonly FacilityAvailability $availability) {}

    public function partyChanged(User $actor, ReservationUnit $unit): void
    {
        // A separately ordered activity has its own party, independent of room occupancy.
    }

    public function datesChanged(?User $actor, ReservationUnit $unit, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): void
    {
        if (! Feature::for($unit->property)->active(Facilities::class)) {
            return;
        }
        $this->lockReservation($unit);
        $all = $this->bookings($unit)->where('reservation_unit_id', $unit->id)->orderBy('facility_id')->orderBy('id')->get();
        $shift = (int) $oldArrival->diffInDays($unit->arrival_date);
        foreach ($all as $booking) {
            $date = $booking->booking_date->addDays($shift);
            if ($date->gt($unit->departure_date)) {
                ($this->cancel)($actor, $booking);
            } elseif (! $date->isSameDay($booking->booking_date)) {
                $this->move($booking, $date->toDateString());
            }
        }
    }

    public function cancelled(?User $actor, ReservationUnit $unit): void
    {
        if (! Feature::for($unit->property)->active(Facilities::class)) {
            return;
        }
        $this->lockReservation($unit);
        $otherLive = ReservationUnit::query()->where('property_id', $unit->property_id)->where('reservation_id', $unit->reservation_id)
            ->whereKeyNot($unit->id)->whereIn('status', UnitStatus::holdingInventory())->exists();
        $bookings = $this->bookings($unit)->when($otherLive, fn ($query) => $query->where('reservation_unit_id', $unit->id))->orderBy('id')->get();
        foreach ($bookings as $booking) {
            ($this->cancel)($actor, $booking);
        }
    }

    private function lockReservation(ReservationUnit $unit): void
    {
        Reservation::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->reservation_id, ['id']);
    }

    /** @return Builder<FacilityBooking> */
    private function bookings(ReservationUnit $unit): Builder
    {
        return FacilityBooking::query()->where('property_id', $unit->property_id)->where('reservation_id', $unit->reservation_id)
            ->where('status', '!=', FacilityBookingStatus::Cancelled);
    }

    private function move(FacilityBooking $booking, string $date): void
    {
        $facility = Facility::query()->where('property_id', $booking->property_id)->lockForUpdate()->findOrFail($booking->facility_id);
        $booking = FacilityBooking::query()->where('property_id', $booking->property_id)->lockForUpdate()->findOrFail($booking->id);
        if (FolioLine::query()->where('property_id', $booking->property_id)->where('idempotency_key', 'facility:'.$booking->id)->exists()) {
            throw ActionRefused::because(__('Cancel and rebook the posted activity before moving this stay.'), 'facility_booking_posted');
        }
        $left = $this->availability->placesLeft($facility, $date, $booking->starts_at, $booking->ends_at, $booking->id);
        if ($left < ($booking->private ? $facility->capacity : $booking->quantity)) {
            throw ActionRefused::because(__('The activity is full on the new date. Choose another date.'), 'facility_full');
        }
        $booking->forceFill(['booking_date' => $date])->save();
    }
}
