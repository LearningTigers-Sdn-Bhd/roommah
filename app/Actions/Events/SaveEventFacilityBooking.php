<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Actions\Facilities\UpdatePostedFacilityBooking;
use App\Enums\Events\EventStatus;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Folio\FolioStatus;
use App\Exceptions\ActionRefused;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\Facilities\FacilityBookingTerms;
use Illuminate\Support\Facades\DB;

/** Books a facility for an event. A Tentative event holds places without blocking; a Confirmed event takes them. */
final class SaveEventFacilityBooking
{
    public function __construct(private readonly FacilityBookingTerms $terms, private readonly UpdatePostedFacilityBooking $posted) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, Event $event, Facility $facility, array $input, ?FacilityBooking $existing = null): FacilityBooking
    {
        return DB::transaction(function () use ($actor, $event, $facility, $input, $existing): FacilityBooking {
            $event = Event::query()->where('property_id', $event->property_id)->lockForUpdate()->findOrFail($event->id);
            if (! in_array($event->status, [EventStatus::Tentative, EventStatus::Confirmed], true)) {
                throw ActionRefused::because(__('Only a tentative or confirmed event takes bookings.'), 'event_closed');
            }
            $facility = Facility::query()->where('property_id', $event->property_id)->with(['chargeItem.transactionCode', 'sessions'])
                ->lockForUpdate()->findOrFail($facility->id);
            $booking = $existing === null ? new FacilityBooking : FacilityBooking::query()->where('property_id', $event->property_id)
                ->where('event_id', $event->id)->where('facility_id', $facility->id)->lockForUpdate()->findOrFail($existing->id);
            if ($booking->exists && $booking->status === FacilityBookingStatus::Cancelled) {
                throw ActionRefused::because(__('A cancelled booking cannot change. Make a new booking.'), 'facility_booking_cancelled');
            }
            if ($booking->exists && FolioLine::query()->where('property_id', $event->property_id)->where('idempotency_key', 'facility:'.$booking->id)->exists()) {
                return ($this->posted)($actor, $booking, $input);
            }
            $folio = Folio::query()->where('property_id', $event->property_id)->where('event_id', $event->id)->lockForUpdate()->firstOrFail();
            if ($folio->status !== FolioStatus::Open) {
                throw ActionRefused::because(__('Reopen the event folio before booking.'), 'folio_not_open');
            }
            $held = $event->status === EventStatus::Tentative;
            $attributes = $this->terms->prepare($facility, $input, $booking->exists ? $booking : null, $held);
            if ($attributes['booking_date'] < $event->starts_on->toDateString() || $attributes['booking_date'] > $event->ends_on->toDateString()) {
                throw ActionRefused::because(__('Choose a date within the event dates.'), 'booking_outside_event');
            }
            if (! $booking->exists) {
                $booking->forceFill(['property_id' => $event->property_id, 'event_id' => $event->id, 'facility_id' => $facility->id,
                    'status' => $held ? FacilityBookingStatus::Tentative : FacilityBookingStatus::Confirmed, 'created_by' => $actor->id]);
            }
            $booking->forceFill([...$attributes, 'folio_id' => $folio->id])->save();
            $this->posted->log($actor, $booking, $booking->wasRecentlyCreated ? 'facility_booking.created' : 'facility_booking.updated');

            return $booking;
        }, 3);
    }
}
