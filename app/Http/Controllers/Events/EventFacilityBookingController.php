<?php

declare(strict_types=1);

namespace App\Http\Controllers\Events;

use App\Actions\Events\SaveEventFacilityBooking;
use App\Http\Requests\Events\EventFacilityBookingRequest;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class EventFacilityBookingController
{
    public function store(EventFacilityBookingRequest $request, Property $property, Event $event, SaveEventFacilityBooking $save): RedirectResponse
    {
        $input = $request->validated();
        $facility = Facility::query()->where('property_id', $property->id)->findOrFail((int) $input['facility_id']);
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $event, $facility, $input);

        return back();
    }

    public function update(EventFacilityBookingRequest $request, Property $property, Event $event, FacilityBooking $facilityBooking, SaveEventFacilityBooking $save): RedirectResponse
    {
        abort_unless($facilityBooking->event_id === $event->id, 404);
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $event, $facilityBooking->facility, $request->validated(), $facilityBooking);

        return back();
    }
}
