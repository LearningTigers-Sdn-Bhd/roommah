<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Enums\Facilities\FacilityBookedBy;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Exceptions\ActionRefused;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Facilities\FacilityBookingTerms;
use Illuminate\Support\Facades\DB;

final class SaveFacilityBooking
{
    public function __construct(private readonly FacilityBookingTerms $terms, private readonly FacilityChargeTarget $target) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, Reservation $reservation, Facility $facility, array $input, ?FacilityBooking $existing = null): FacilityBooking
    {
        return DB::transaction(function () use ($actor, $reservation, $facility, $input, $existing): FacilityBooking {
            $reservation = Reservation::query()->where('property_id', $reservation->property_id)->lockForUpdate()->findOrFail($reservation->id);
            $facility = Facility::query()->where('property_id', $reservation->property_id)->with(['chargeItem.transactionCode', 'sessions'])
                ->lockForUpdate()->findOrFail($facility->id);
            $booking = $existing === null ? new FacilityBooking : FacilityBooking::query()->where('property_id', $reservation->property_id)
                ->where('reservation_id', $reservation->id)->where('facility_id', $facility->id)->lockForUpdate()->findOrFail($existing->id);
            if ($booking->exists && $booking->status === FacilityBookingStatus::Cancelled) {
                throw ActionRefused::because(__('A cancelled booking cannot change. Make a new booking.'), 'facility_booking_cancelled');
            }
            if ($booking->exists && FolioLine::query()->where('property_id', $reservation->property_id)->where('idempotency_key', 'facility:'.$booking->id)->exists()) {
                return $this->updatePosted($actor, $booking, $input);
            }
            $unitId = (int) ($input['reservation_unit_id'] ?? $booking->reservation_unit_id ?? 0) ?: null;
            $unit = $this->target->unit($reservation, $unitId);
            $folio = $this->target->forReservation($reservation, $unit, $facility, (int) ($input['folio_id'] ?? $booking->folio_id ?? 0) ?: null);
            $attributes = $this->terms->prepare($facility, $input, $booking->exists ? $booking : null);
            $this->assertUnitDates($unitId, $unit->arrival_date->toDateString(), $unit->departure_date->toDateString(), $attributes['booking_date']);
            if (! $booking->exists) {
                $booking->forceFill(['property_id' => $reservation->property_id, 'reservation_id' => $reservation->id,
                    'facility_id' => $facility->id, 'status' => FacilityBookingStatus::Confirmed, 'created_by' => $actor->id]);
            }
            $booking->forceFill([...$attributes, 'reservation_unit_id' => $unitId, 'folio_id' => $folio->id])->save();
            $this->log($actor, $booking, $booking->wasRecentlyCreated ? 'facility_booking.created' : 'facility_booking.updated');

            return $booking;
        }, 3);
    }

    private function assertUnitDates(?int $unitId, string $arrival, string $departure, string $date): void
    {
        if ($unitId !== null && ($date < $arrival || $date > $departure)) {
            throw ActionRefused::because(__('Choose a date within the selected room stay.'), 'booking_outside_stay');
        }
    }

    /** @param array<string, mixed> $input */
    private function updatePosted(User $actor, FacilityBooking $booking, array $input): FacilityBooking
    {
        if (array_diff_key($input, ['children' => true, 'notes' => true]) !== []) {
            throw ActionRefused::because(__('Only guest counts by age and notes can change after posting.'), 'facility_booking_posted');
        }
        $children = $booking->booked_by === FacilityBookedBy::Person ? (int) ($input['children'] ?? $booking->children) : 0;
        if ($children > $booking->quantity) {
            throw ActionRefused::because(__('Children cannot exceed the guest count.'), 'children_exceed_guests');
        }
        $booking->forceFill(['children' => $children, 'notes' => array_key_exists('notes', $input) ? $input['notes'] : $booking->notes])->save();
        $this->log($actor, $booking, 'facility_booking.updated');

        return $booking;
    }

    private function log(User $actor, FacilityBooking $booking, string $event): void
    {
        if (! $booking->wasRecentlyCreated && ! $booking->wasChanged()) {
            return;
        }
        activity()->performedOn($booking)->causedBy($actor)->event($event)
            ->withProperties(['facility_id' => $booking->facility_id, 'reservation_id' => $booking->reservation_id])
            ->tap(static function (Activity $activity) use ($booking): void {
                $activity->property_id = $booking->property_id;
            })->log('Facility booking saved');
    }
}
