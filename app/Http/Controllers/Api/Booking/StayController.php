<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Booking;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\CalendarRequest;
use App\Http\Requests\BookingEngine\PriceBookingBasketRequest;
use App\Http\Requests\BookingEngine\StayRequest;
use App\Http\Resources\Booking\BookingCalendarDayResource;
use App\Http\Resources\Booking\BookingOfferResource;
use App\Http\Resources\Booking\BookingSearchResultResource;
use App\Http\Responses\ApiError;
use App\Models\BookingEngine\BookingClient;
use App\Models\Property\Property;
use App\Services\BookingEngine\BookingBasket;
use App\Services\BookingEngine\BookingCalendar;
use App\Services\BookingEngine\BookingOffers;
use App\Services\BookingEngine\BookingSearch;
use App\Services\BookingEngine\BookingWindow;
use Illuminate\Http\JsonResponse;

final class StayController extends Controller
{
    /**
     * @return array<int, mixed>
     */
    public function calendar(CalendarRequest $request, BookingCalendar $calendar): array
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        return BookingCalendarDayResource::collection($calendar->forRange($property, $request->from(), $request->to()))->resolve($request);
    }

    /**
     * @return array<int, mixed>|JsonResponse
     */
    public function offers(StayRequest $request, BookingOffers $offers, BookingWindow $window): JsonResponse|array
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        if (! $window->contains($property, $request->arrival())) {
            return $this->outsideWindow();
        }

        return BookingOfferResource::collection($offers->forStay(
            $property,
            $request->arrival(),
            $request->departure(),
            $request->integer('adults'),
            $request->childAges(),
            $request->nationality(),
        ))->resolve($request);
    }

    /**
     * The price of the rooms a guest chose. With no nationality, the guest is priced as a local guest.
     */
    public function pricing(PriceBookingBasketRequest $request, BookingBasket $basket, BookingWindow $window): JsonResponse
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');

        if (! $window->contains($property, $request->arrival())) {
            return $this->outsideWindow();
        }

        $price = $basket->price(
            $property,
            $request->arrival(),
            $request->departure(),
            $request->lines(),
            $request->nationality() ?? (string) $property->country_code,
        );

        if ($price->refusal !== null) {
            return ApiError::response($price->refusal, (string) $price->message, 422);
        }

        return response()->json([
            'currency' => $price->onlineTotal?->getCurrency()->getCurrencyCode(),
            'online_total' => (string) $price->onlineTotal?->getAmount(),
            'pay_at_property' => (string) $price->deskTotal?->getAmount(),
            'lines' => BookingOfferResource::collection($price->offers ?? [])->resolve($request),
        ]);
    }

    /**
     * @return array<int, mixed>
     */
    public function search(StayRequest $request, BookingSearch $search): array
    {
        /** @var BookingClient $client */
        $client = $request->attributes->get('booking_client');

        return BookingSearchResultResource::collection($search->lowestPrices(
            $client,
            $request->arrival(),
            $request->departure(),
            $request->integer('adults'),
            $request->childAges(),
        ))->resolve($request);
    }

    private function outsideWindow(): JsonResponse
    {
        return ApiError::response('outside_window', __('Choose an arrival from today to :months months ahead.', ['months' => BookingWindow::MONTHS_AHEAD]), 422);
    }
}
