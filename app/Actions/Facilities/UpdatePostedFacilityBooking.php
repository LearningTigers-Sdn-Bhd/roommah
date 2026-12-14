<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Enums\Facilities\FacilityBookedBy;
use App\Exceptions\ActionRefused;
use App\Models\Facilities\FacilityBooking;
use App\Models\Platform\Activity;
use App\Models\User;

/** A posted booking has a charge on the ledger, so only its children count and notes may change. */
final class UpdatePostedFacilityBooking
{
    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, FacilityBooking $booking, array $input): FacilityBooking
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

    public function log(User $actor, FacilityBooking $booking, string $event): void
    {
        if (! $booking->wasRecentlyCreated && ! $booking->wasChanged()) {
            return;
        }
        activity()->performedOn($booking)->causedBy($actor)->event($event)
            ->withProperties(['facility_id' => $booking->facility_id, 'reservation_id' => $booking->reservation_id, 'event_id' => $booking->event_id])
            ->tap(static function (Activity $activity) use ($booking): void {
                $activity->property_id = $booking->property_id;
            })->log('Facility booking saved');
    }
}
