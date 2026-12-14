<?php

declare(strict_types=1);

namespace App\Http\Controllers\Events;

use App\Models\Events\Event;
use App\Models\Property\Property;
use App\Services\Events\EventBookingSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EventBookingController
{
    public function bookings(Property $property, Event $event, EventBookingSummary $summary): JsonResponse
    {
        return response()->json(['bookings' => $summary->bookings($event)]);
    }

    /** `?prices=0` leaves the prices out; an event with no company payer ignores it. */
    public function summary(Request $request, Property $property, Event $event, EventBookingSummary $summary): JsonResponse
    {
        return response()->json($summary->for($property, $event, $request->boolean('prices', true)));
    }
}
