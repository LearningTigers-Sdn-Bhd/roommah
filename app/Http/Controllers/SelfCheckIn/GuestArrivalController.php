<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\SelfCheckIn\CheckInGuestStay;
use App\Actions\SelfCheckIn\RetryGuestStayPin;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Responses\ApiError;
use App\Models\Property\Property;
use App\Services\SelfCheckIn\GuestArrivalStatus;
use App\Services\SelfCheckIn\GuestStayPin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuestArrivalController extends Controller
{
    public function eligibility(Request $request, Property $property, GuestArrivalStatus $eligibility): JsonResponse
    {
        $reason = $eligibility->refusal(RequireStayAccess::stay($request));

        return response()->json(['eligible' => $reason === null, 'reason' => $reason]);
    }

    public function checkIn(Request $request, Property $property, CheckInGuestStay $checkIn): JsonResponse
    {
        try {
            $checkIn($property, RequireStayAccess::grantId($request));
        } catch (ActionRefused $refused) {
            return ApiError::response($refused->errorCode, $refused->getMessage(), $refused->status);
        }

        return response()->json(['checkedIn' => true]);
    }

    public function retryPin(Request $request, Property $property, RetryGuestStayPin $retry): JsonResponse
    {
        try {
            $retry($property, RequireStayAccess::grantId($request));
        } catch (ActionRefused $refused) {
            return ApiError::response($refused->errorCode, $refused->getMessage(), $refused->status);
        }

        return response()->json(['status' => 'pending'], 202);
    }

    public function pin(Request $request, Property $property, GuestStayPin $pin): JsonResponse
    {
        try {
            return response()->json($pin->for($property, RequireStayAccess::grantId($request)));
        } catch (ActionRefused $refused) {
            return ApiError::response($refused->errorCode, $refused->getMessage(), $refused->status);
        }
    }
}
