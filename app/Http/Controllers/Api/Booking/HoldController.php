<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Booking;

use App\Actions\BookingEngine\CreateBookingHold;
use App\Actions\BookingEngine\ReleaseBookingHold;
use App\Actions\BookingEngine\StartBookingHoldPayment;
use App\Data\BookingEngine\BookingHoldPaymentResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\HoldPaymentRequest;
use App\Http\Requests\BookingEngine\StoreBookingHoldRequest;
use App\Http\Resources\Booking\BookingHoldPaymentResource;
use App\Http\Resources\Booking\BookingHoldResource;
use App\Http\Responses\ApiError;
use App\Integrations\Curlec\CurlecGateway;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\BookingHold;
use App\Models\Property\Property;
use App\Services\BookingEngine\GuestAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HoldController extends Controller
{
    public function store(StoreBookingHoldRequest $request, CreateBookingHold $createBookingHold, GuestAddress $address): JsonResponse
    {
        /** @var Property $property */
        $property = $request->attributes->get('booking_property');
        /** @var BookingClient $client */
        $client = $request->attributes->get('booking_client');
        $guestIp = $address->trusted($request->header('X-Guest-IP'), $client);
        $result = ($createBookingHold)($client, $property, $request->holdData($guestIp));

        if ($result->hold === null) {
            return ApiError::response(
                (string) $result->refusal,
                (string) $result->message,
                422,
                details: array_filter(['current_total' => $result->currentTotal], static fn (?string $value): bool => $value !== null),
            );
        }

        $result->hold->load('property.settings');

        return response()->json([
            ...(new BookingHoldResource($result->hold))->resolve($request),
            'pay_at_property' => (string) $result->deskTotal,
        ], 201);
    }

    public function show(Request $request, string $token): JsonResponse
    {
        $hold = $this->hold($request, $token);

        return $hold === null
            ? $this->notFound()
            : response()->json((new BookingHoldResource($hold))->resolve($request));
    }

    public function destroy(Request $request, string $token, ReleaseBookingHold $releaseBookingHold): JsonResponse
    {
        $hold = $this->hold($request, $token);

        if ($hold === null) {
            return $this->notFound();
        }

        if (! ($releaseBookingHold)($hold)) {
            return ApiError::response('hold_not_open', __('This hold can no longer be released.'), 422);
        }

        return response()->json((new BookingHoldResource($hold))->resolve($request));
    }

    /**
     * Start paying for a hold. `payment_unavailable` answers 503, so the client can retry with the same key.
     */
    public function payment(HoldPaymentRequest $request, string $token, StartBookingHoldPayment $startBookingHoldPayment, CurlecGateway $gateway): JsonResponse
    {
        $hold = $this->hold($request, $token);

        if ($hold === null) {
            return $this->notFound();
        }

        /** @var BookingClient $client */
        $client = $request->attributes->get('booking_client');
        $result = ($startBookingHoldPayment)($client, $hold, $request->returnUrl());

        if ($result->payment === null) {
            $status = match ($result->refusal) {
                BookingHoldPaymentResult::REFUSAL_PROPERTY_NOT_FOUND => 404,
                BookingHoldPaymentResult::REFUSAL_PAYMENT_UNAVAILABLE => 503,
                default => 422,
            };

            return ApiError::response((string) $result->refusal, (string) $result->message, $status);
        }

        $result->payment->load('hold.property.settings');

        return response()->json((new BookingHoldPaymentResource($result->payment, $gateway->keyId($result->payment->mode)))->resolve($request));
    }

    /**
     * A client reaches only the holds it made.
     */
    private function hold(Request $request, string $token): ?BookingHold
    {
        /** @var BookingClient $client */
        $client = $request->attributes->get('booking_client');

        return BookingHold::query()
            ->with('property.settings')
            ->where('booking_client_id', $client->id)
            ->where('token', $token)
            ->first();
    }

    private function notFound(): JsonResponse
    {
        return ApiError::response('hold_not_found', __('We could not find that hold.'), 404);
    }
}
