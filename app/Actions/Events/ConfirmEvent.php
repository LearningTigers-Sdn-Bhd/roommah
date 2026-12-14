<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Enums\Events\EventStatus;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Exceptions\ActionRefused;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Facilities\FacilityAvailability;
use Illuminate\Support\Facades\DB;

final class ConfirmEvent
{
    public function __construct(private readonly FacilityAvailability $availability) {}

    /**
     * Tentative to Confirmed, with the event's Tentative facility bookings. Each booking is checked in turn against the
     * Confirmed ones, including the bookings of this event confirmed just before it. One that no longer fits refuses
     * the whole confirmation, and nothing is written.
     */
    public function __invoke(User $actor, Event $event): Event
    {
        return DB::transaction(function () use ($actor, $event): Event {
            $current = Event::query()->where('property_id', $event->property_id)->lockForUpdate()->findOrFail($event->id);

            if ($current->status !== EventStatus::Tentative) {
                throw ActionRefused::because(__('Only a tentative event can be confirmed.'), 'event_not_tentative');
            }

            $bookings = FacilityBooking::query()->where('property_id', $current->property_id)->where('event_id', $current->id)
                ->where('status', FacilityBookingStatus::Tentative)->orderBy('id')->get();
            $facilities = Facility::query()->where('property_id', $current->property_id)->whereKey($bookings->pluck('facility_id')->unique()->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($bookings as $booking) {
                $facility = $facilities->get($booking->facility_id);
                $left = $this->availability->placesLeft($facility, $booking->booking_date->toDateString(), $booking->starts_at, $booking->ends_at, $booking->id);
                if ($booking->quantity > $left || ($booking->private && $left < $facility->capacity)) {
                    throw ActionRefused::because(__(':facility is full at this time. Move or cancel its booking first.', ['facility' => $facility->name]), 'facility_full');
                }
                $booking->forceFill(['status' => FacilityBookingStatus::Confirmed])->save();
            }

            $current->forceFill(['status' => EventStatus::Confirmed])->save();

            activity()->performedOn($current)->causedBy($actor)->event('events.confirmed')
                ->withProperties(['facility_booking_ids' => $bookings->pluck('id')->all()])
                ->tap(static function (Activity $activity) use ($current): void {
                    $activity->property_id = $current->property_id;
                })->log('Event confirmed');

            return $current;
        }, 3);
    }
}
