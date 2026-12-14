<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Booking;

use App\Http\Controllers\Controller;
use App\Http\Resources\Booking\BookingListedPropertyResource;
use App\Http\Resources\Booking\BookingPropertyResource;
use App\Http\Resources\Booking\BookingRoomTypeResource;
use App\Http\Resources\Booking\BookingSiteResource;
use App\Models\BookingEngine\BookingClient;
use App\Models\Property\Property;
use App\Services\BookingEngine\BookingClientReach;
use App\Services\BookingEngine\BookingContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ContentController extends Controller
{
    /**
     * @return array<int, mixed>
     */
    public function properties(Request $request, BookingClientReach $reach): array
    {
        /** @var BookingClient $client */
        $client = $request->attributes->get('booking_client');

        return BookingListedPropertyResource::collection($reach->properties($client))->resolve($request);
    }

    public function site(Request $request, BookingContent $content): JsonResponse
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        return response()->json((new BookingSiteResource($content->site($property)))->resolve($request));
    }

    public function property(Request $request, BookingContent $content): JsonResponse
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        return response()->json((new BookingPropertyResource($content->property($property)))->resolve($request));
    }

    /**
     * @return array<int, mixed>
     */
    public function roomTypes(Request $request, BookingContent $content): array
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        return BookingRoomTypeResource::collection($content->roomTypes($property))->resolve($request);
    }
}
