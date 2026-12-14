<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\CancelFacilityBooking;
use App\Actions\Facilities\PostFacilityBooking;
use App\Actions\Facilities\SaveFacilityBooking;
use App\Http\Requests\Facilities\FacilityBookingRequest;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class FacilityBookingController
{
    public function store(FacilityBookingRequest $request, Property $property, SaveFacilityBooking $save): RedirectResponse
    {
        $input = $request->validated();
        $reservation = Reservation::query()->where('property_id', $property->id)->whereKey((int) $input['reservation_id'])->firstOrFail();
        $facility = Facility::query()->where('property_id', $property->id)->whereKey((int) $input['facility_id'])->firstOrFail();
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $reservation, $facility, $input);

        return back();
    }

    public function update(FacilityBookingRequest $request, Property $property, FacilityBooking $facilityBooking, SaveFacilityBooking $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $facilityBooking->reservation, $facilityBooking->facility, $request->validated(), $facilityBooking);

        return back();
    }

    public function post(Request $request, Property $property, FacilityBooking $facilityBooking, PostFacilityBooking $post): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $post($actor, $facilityBooking);

        return back();
    }

    public function cancel(Request $request, Property $property, FacilityBooking $facilityBooking, CancelFacilityBooking $cancel): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $cancel($actor, $facilityBooking);

        return back();
    }
}
