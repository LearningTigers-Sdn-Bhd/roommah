<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\SelfCheckIn\ConfirmGuestStayPayment;
use App\Actions\SelfCheckIn\StartGuestStayPayment;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Requests\SelfCheckIn\ConfirmStayPaymentRequest;
use App\Http\Responses\ApiError;
use App\Models\Property\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuestStayPaymentController extends Controller
{
    public function start(Request $request, Property $property, StartGuestStayPayment $start): JsonResponse
    {
        try {
            return response()->json($start($property, RequireStayAccess::grantId($request)));
        } catch (ActionRefused $refused) {
            return ApiError::response($refused->errorCode, $refused->getMessage(), $refused->status);
        }
    }

    public function confirm(ConfirmStayPaymentRequest $request, Property $property, ConfirmGuestStayPayment $confirm): JsonResponse
    {
        try {
            $paid = $confirm(RequireStayAccess::stay($request), $request->validated('order_id'), $request->validated('payment_id'), $request->validated('signature'));
        } catch (ActionRefused $refused) {
            return ApiError::response($refused->errorCode, $refused->getMessage(), $refused->status);
        }

        return response()->json(['paid' => $paid], $paid ? 200 : 202);
    }
}
