<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Booking;

use App\Actions\BookingEngine\CancelBookingOnline;
use App\Data\BookingEngine\CancelBookingOnlineResult;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\CancelOnlineBookingRequest;
use App\Http\Requests\BookingEngine\FindOnlineBookingRequest;
use App\Http\Resources\Booking\ManagedBookingResource;
use App\Http\Responses\ApiError;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\BookingHold;
use App\Models\Property\Property;
use App\Services\BookingEngine\BookingLookupLockout;
use App\Services\BookingEngine\GuestAddress;
use App\Services\BookingEngine\OnlineBookingLookup;
use App\Services\BookingEngine\OnlineCancellationQuotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The guest's Manage booking endpoints. The hold's long random token is the booking token. The endpoints that take it do
 * not check the property's reach, because a booking made before the flag went off still works.
 */
final class ManageBookingController extends Controller
{
    /**
     * Swap a booking's short code and email for its token. Every miss answers the same 404.
     */
    public function find(FindOnlineBookingRequest $request, OnlineBookingLookup $lookup, BookingLookupLockout $lockout, GuestAddress $address): JsonResponse
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');
        /** @var BookingClient $client */
        $client = $request->attributes->get('booking_client');
        $guestIp = $address->forLookup($request->header('X-Guest-IP'), $client, (string) $request->ip());

        if (! $lockout->attempt($property, $guestIp)) {
            return ApiError::response('rate_limited', __('Too many requests. Wait a moment and try again.'), 429, [
                'Retry-After' => (string) $lockout->retryAfter($property, $guestIp),
            ]);
        }

        $hold = $lookup->find($client, $property, $request->string('short_code')->toString(), $request->string('email')->toString());

        if ($hold === null) {
            return $this->notFound();
        }

        $lockout->refund($property, $guestIp);

        return response()->json(['token' => $hold->token]);
    }

    public function show(Request $request, string $token): JsonResponse
    {
        $hold = $this->booking($request, $token);

        return $hold === null
            ? $this->notFound()
            : response()->json((new ManagedBookingResource($hold))->resolve($request));
    }

    public function cancellation(Request $request, string $token, OnlineCancellationQuotes $quotes): JsonResponse
    {
        $hold = $this->booking($request, $token);

        if ($hold === null) {
            return $this->notFound();
        }

        $quote = $quotes->for($hold->reservation);

        return response()->json([
            'can_cancel' => $quote->canCancel(),
            'refusal' => $quote->refusal,
            'message' => $quote->canCancel() ? null : $quote->message(),
            'paid' => $quote->paid,
            'fee' => $quote->fee,
            'tax' => $quote->tax,
            'refund' => $quote->refund,
        ]);
    }

    public function cancel(CancelOnlineBookingRequest $request, string $token, CancelBookingOnline $cancelBookingOnline): JsonResponse
    {
        $hold = $this->booking($request, $token);

        if ($hold === null) {
            return $this->notFound();
        }

        $result = ($cancelBookingOnline)($hold, $request->expectedRefund());

        if ($result->isRefused()) {
            return ApiError::response(
                (string) $result->refusal,
                (string) $result->message,
                $result->refusal === CancelBookingOnlineResult::REFUSAL_REFUND_CHANGED ? 409 : 422,
                details: array_filter(['current_refund' => $result->currentRefund], static fn (?string $value): bool => $value !== null),
            );
        }

        return response()->json(['status' => $hold->reservation->refresh()->status->value, 'refund' => $result->refund]);
    }

    /**
     * A client reaches only the bookings it made. A hold that is not confirmed yet has no booking.
     */
    private function booking(Request $request, string $token): ?BookingHold
    {
        /** @var BookingClient $client */
        $client = $request->attributes->get('booking_client');

        return BookingHold::query()
            ->with(['property.settings', 'reservation.booker', 'reservation.units.roomType'])
            ->where('booking_client_id', $client->id)
            ->where('token', $token)
            ->where('status', BookingHoldStatus::Confirmed->value)
            ->whereNotNull('reservation_id')
            ->first();
    }

    private function notFound(): JsonResponse
    {
        return ApiError::response('booking_not_found', __('We could not find that booking.'), 404);
    }
}
