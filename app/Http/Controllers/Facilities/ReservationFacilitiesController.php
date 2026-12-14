<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Http\Requests\Facilities\FacilityBookingRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\Facilities\FacilityBookingQuote;
use App\Services\Facilities\ReservationFacilities;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ReservationFacilitiesController
{
    public function show(Property $property, Reservation $reservation, ReservationFacilities $facilities): Response
    {
        return Inertia::render('reservations/facilities', $facilities->page($reservation));
    }

    public function quote(FacilityBookingRequest $request, Property $property, FacilityBookingQuote $quote): JsonResponse
    {
        return response()->json($quote->forReservation($property, $request->validated()));
    }
}
