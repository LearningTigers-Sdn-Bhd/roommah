<?php

declare(strict_types=1);

namespace App\Http\Controllers\Packages;

use App\Models\Events\Event;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Services\Packages\PackageOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PackageOptionsController
{
    public function index(Property $property, PackageOptions $options): JsonResponse
    {
        return response()->json($options->plans($property, false));
    }

    public function tours(Property $property, PackageOptions $options): JsonResponse
    {
        return response()->json($options->plans($property, true));
    }

    public function reservationTours(Property $property, Reservation $reservation, PackageOptions $options): JsonResponse
    {
        return response()->json($options->plans($property, true, $reservation->company_id));
    }

    public function eventTours(Property $property, Event $event, PackageOptions $options): JsonResponse
    {
        return response()->json($options->plans($property, true, $event->payer_company_id));
    }

    public function show(Request $request, Property $property, RatePlan $ratePlan, PackageOptions $options): JsonResponse
    {
        return response()->json($options->detail($request->user(), $property, $ratePlan));
    }
}
