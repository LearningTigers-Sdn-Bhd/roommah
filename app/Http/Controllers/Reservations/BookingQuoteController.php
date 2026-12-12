<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\DayUseOffersRequest;
use App\Http\Requests\Reservations\FreeUnitsRequest;
use App\Http\Requests\Reservations\QuoteBookingLineRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Availability\DayUseAvailability;
use App\Services\Availability\FreeUnits;
use App\Services\Rates\DayUseOffers;
use App\Services\Reservations\BookingQuote;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * JSON endpoints for booking form quoting, free room/bed picking, and day-use offers.
 */
final class BookingQuoteController extends Controller
{
    public function quote(
        QuoteBookingLineRequest $request,
        Property $property,
        BookingQuote $bookingQuote,
    ): JsonResponse {
        $validated = $request->validated();
        $childAges = array_values(array_map(intval(...), $validated['child_ages'] ?? []));
        $overrideTotal = isset($validated['override_total']) && $validated['override_total'] !== ''
            ? (string) $validated['override_total']
            : null;

        if ($request->isDayUse()) {
            return response()->json($bookingQuote->dayUseLine(
                $property,
                (int) $validated['room_type_id'],
                (int) $validated['rate_plan_id'],
                CarbonImmutable::parse((string) $validated['arrival_date']),
                (string) $validated['start_time'],
                (int) $validated['hours'],
                (int) $validated['adults'],
                $childAges,
                $request->addOns(),
                $overrideTotal,
            ));
        }

        return response()->json($bookingQuote->line(
            $property,
            (int) $validated['room_type_id'],
            (int) $validated['rate_plan_id'],
            CarbonImmutable::parse((string) $validated['arrival_date']),
            CarbonImmutable::parse((string) $validated['departure_date']),
            (int) $validated['adults'],
            $childAges,
            (int) ($validated['beds'] ?? 1),
            $request->addOns(),
            $overrideTotal,
            (bool) ($validated['whole_room'] ?? false),
        ));
    }

    public function freeUnits(
        FreeUnitsRequest $request,
        Property $property,
        FreeUnits $freeUnits,
        DayUseAvailability $dayUseAvailability,
    ): JsonResponse {
        $validated = $request->validated();
        $roomType = RoomType::query()
            ->where('property_id', $property->id)
            ->active()
            ->find((int) $validated['room_type_id']);

        if ($request->isDayUse()) {
            $startsAt = DayUseOffers::time(DayUseOffers::minutes((string) $validated['start_time']));
            $endsAt = DayUseOffers::endsAt($startsAt, (int) $validated['hours']);

            return response()->json([
                'units' => $roomType === null || $endsAt === null
                    ? []
                    : $dayUseAvailability->freeRooms($roomType, CarbonImmutable::parse((string) $validated['arrival_date']), $startsAt, $endsAt),
            ]);
        }

        $arrival = CarbonImmutable::parse((string) $validated['arrival_date']);
        $departure = CarbonImmutable::parse((string) $validated['departure_date']);

        return response()->json([
            'units' => $roomType === null ? [] : $freeUnits->forStay($roomType, $arrival, $departure),
            'wholeRooms' => $roomType === null ? [] : $freeUnits->wholeRooms($roomType, $arrival, $departure),
        ]);
    }

    public function dayUseOffers(
        DayUseOffersRequest $request,
        Property $property,
        DayUseOffers $dayUseOffers,
    ): JsonResponse {
        $validated = $request->validated();
        $roomType = RoomType::query()
            ->where('property_id', $property->id)
            ->active()
            ->find((int) $validated['room_type_id']);
        $ratePlan = RatePlan::query()
            ->where('property_id', $property->id)
            ->active()
            ->find((int) $validated['rate_plan_id']);

        return response()->json([
            'offers' => $roomType === null || $ratePlan === null
                ? []
                : $dayUseOffers->forStart(
                    $ratePlan,
                    $roomType,
                    CarbonImmutable::parse((string) $validated['date']),
                    (string) $validated['start_time'],
                ),
        ]);
    }
}
