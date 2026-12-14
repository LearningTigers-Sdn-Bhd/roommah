<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\BookingEngine\ReleaseBookingHold;
use App\Actions\BookingEngine\StartBookingHoldPayment;
use App\Actions\SelfCheckIn\CreateWalkInHold;
use App\Data\BookingEngine\NewBookingHoldData;
use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\SelfCheckIn\WalkInRequest;
use App\Http\Responses\ApiError;
use App\Integrations\Curlec\CurlecGateway;
use App\Models\Property\Property;
use App\Services\SelfCheckIn\WalkInAvailability;
use App\Services\SelfCheckIn\WalkInBookingView;
use Brick\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WalkInController extends Controller
{
    public function search(WalkInRequest $request, Property $property, WalkInBookingView $view): JsonResponse
    {
        try {
            $offers = $view->search($property, (int) $request->validated('nights'), (int) $request->validated('adults'), $this->ages($request), $request->validated('nationality'));
        } catch (ActionRefused $error) {
            return ApiError::response($error->errorCode, $error->getMessage(), $error->status);
        }

        return response()->json(['offers' => $offers]);
    }

    public function hold(WalkInRequest $request, Property $property, WalkInAvailability $availability, CreateWalkInHold $create, WalkInBookingView $view): JsonResponse
    {
        try {
            $day = $availability->day($property);
            $id = $request->session()->get($this->key($property));
            $existing = is_int($id) ? $view->hold($property, $id) : null;
            if ($existing !== null && $existing->status === BookingHoldStatus::Held && $existing->expires_at->isFuture()) {
                return ApiError::response('hold_exists', __('Finish payment or release your existing hold first.'), 409);
            }
            $peer = $request->server('REMOTE_ADDR');
            $hold = $create($property, new NewBookingHoldData($day, $day->addDays((int) $request->validated('nights')),
                $request->validated('total'), $request->validated('name'), $request->validated('email'), $request->validated('phone'), $request->validated('nationality'),
                [new NewBookingHoldLineData((int) $request->validated('room_type_id'), (int) $request->validated('rate_plan_id'), (int) $request->validated('adults'), $this->ages($request))],
                guestIp: is_string($peer) ? $peer : null));
        } catch (ActionRefused $error) {
            return ApiError::response($error->errorCode, $error->getMessage(), $error->status);
        }
        $request->session()->put($this->key($property), $hold->id);

        return response()->json(['expiresAt' => $hold->expires_at->toIso8601String()], 201);
    }

    public function payment(Request $request, Property $property, WalkInBookingView $view, WalkInAvailability $availability, StartBookingHoldPayment $start, CurlecGateway $gateway): JsonResponse
    {
        $id = $request->session()->get($this->key($property));
        $hold = is_int($id) ? $view->hold($property, $id) : null;
        abort_if($hold === null, 404);
        try {
            $availability->day($property);
        } catch (ActionRefused $error) {
            return ApiError::response($error->errorCode, $error->getMessage(), $error->status);
        }
        $result = $start(null, $hold);
        $order = $result->payment;
        if ($order === null) {
            return ApiError::response($result->refusal ?? 'payment_unavailable', $result->message ?? __('Ask the front desk for help.'), 409);
        }
        $currency = $property->settings->currency;

        return response()->json(['orderId' => $order->order_id, 'key' => $gateway->keyId($order->mode),
            'amount' => Money::of($order->amount, $currency)->getMinorAmount()->toInt(), 'currency' => $currency]);
    }

    public function status(Request $request, Property $property, WalkInBookingView $view): JsonResponse
    {
        $id = $request->session()->get($this->key($property));
        $hold = is_int($id) ? $view->hold($property, $id) : null;
        abort_if($hold === null, 404);
        $status = $hold->status === BookingHoldStatus::Held && $hold->expires_at->lte(now()) ? BookingHoldStatus::Expired : $hold->status;

        return response()->json(['status' => $status->value, 'bookingCode' => $hold->reservation()->where('property_id', $property->id)->first()?->short_code]);
    }

    public function release(Request $request, Property $property, WalkInBookingView $view, ReleaseBookingHold $release): JsonResponse
    {
        $id = $request->session()->get($this->key($property));
        $hold = is_int($id) ? $view->hold($property, $id) : null;
        abort_if($hold === null, 404);
        $release($hold);

        return response()->json(['released' => $hold->refresh()->status === BookingHoldStatus::Expired]);
    }

    /** @return list<int> */
    private function ages(WalkInRequest $request): array
    {
        return array_values(array_map(intval(...), $request->validated('child_ages', [])));
    }

    private function key(Property $property): string
    {
        return 'self-check-in.walk-in.'.$property->id;
    }
}
