<?php

declare(strict_types=1);

namespace App\Http\Controllers\Packages;

use App\Actions\Packages\BookPackage;
use App\Actions\Packages\BookTour;
use App\Actions\Packages\ChangePackage;
use App\Http\Requests\Packages\MovePackageRequest;
use App\Http\Requests\Packages\PackageBookingRequest;
use App\Http\Requests\Packages\TourRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\Packages\PackageQuote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PackageBookingController
{
    public function quote(PackageBookingRequest $request, Property $property, PackageQuote $quote): JsonResponse
    {
        return response()->json($quote->forProperty($property, $request->validated()));
    }

    public function store(PackageBookingRequest $request, Property $property, BookPackage $book): JsonResponse
    {
        $sale = $book($request->user(), $property, $request->validated());

        return response()->json(['reservation_id' => $sale->id, 'reference' => $sale->reference], 201);
    }

    public function tour(TourRequest $request, Property $property, BookTour $book): JsonResponse
    {
        $booking = $book($request->user(), $property, $request->validated());

        return response()->json(['facility_booking_id' => $booking->id, 'amount' => $booking->unit_amount], 201);
    }

    public function move(MovePackageRequest $request, Property $property, Reservation $reservation, ChangePackage $change): JsonResponse
    {
        $change($request->user(), $reservation, $request->validated('arrival'));

        return response()->json(['reservation_id' => $reservation->id]);
    }

    public function cancel(Request $request, Property $property, Reservation $reservation, ChangePackage $change): JsonResponse
    {
        $change($request->user(), $reservation, null);

        return response()->json(['reservation_id' => $reservation->id]);
    }
}
