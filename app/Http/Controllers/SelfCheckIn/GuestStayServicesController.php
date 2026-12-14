<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\SelfCheckIn\CheckOutGuestStay;
use App\Actions\SelfCheckIn\SubmitGuestStayRequest;
use App\Enums\GuestRequests\GuestRequestType;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Requests\SelfCheckIn\GuestStayRequest;
use App\Http\Responses\ApiError;
use App\Models\Property\Property;
use App\Services\SelfCheckIn\GuestPropertyServices;
use App\Services\SelfCheckIn\GuestStayBill;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuestStayServicesController extends Controller
{
    public function bill(Request $request, Property $property, GuestStayBill $bill): JsonResponse
    {
        return response()->json($bill->for(RequireStayAccess::stay($request)));
    }

    public function receipt(Request $request, Property $property, int $receipt, GuestStayBill $bill): JsonResponse
    {
        $data = $bill->receipt(RequireStayAccess::stay($request), $receipt);
        abort_if($data === null, 404);

        return response()->json($data);
    }

    public function information(Request $request, Property $property, GuestPropertyServices $information): JsonResponse
    {
        abort_unless(RequireStayAccess::stay($request)->status === UnitStatus::CheckedIn, 404);

        return response()->json($information->for($property));
    }

    public function submit(GuestStayRequest $request, Property $property, SubmitGuestStayRequest $submit): JsonResponse
    {
        $refund = $request->routeIs('self-check-in.refund-request');
        $type = $refund ? GuestRequestType::Other : GuestRequestType::from($request->validated('type'));

        return $this->write(fn () => $submit($property, RequireStayAccess::grantId($request), $type, $request->validated('details'), $refund), ['requested' => true], 201);
    }

    public function checkout(Request $request, Property $property, CheckOutGuestStay $checkout): JsonResponse
    {
        return $this->write(function () use ($request, $property, $checkout): void {
            $checkout($property, RequireStayAccess::grantId($request));
            $request->session()->forget(RequireStayAccess::sessionKey($property));
        }, ['checkedOut' => true]);
    }

    /**
     * @param  Closure(): void  $action
     * @param  array<string, bool>  $result
     */
    private function write(Closure $action, array $result, int $status = 200): JsonResponse
    {
        try {
            $action();
        } catch (ActionRefused $refused) {
            return ApiError::response($refused->errorCode, $refused->getMessage(), $refused->status);
        }

        return response()->json($result, $status);
    }
}
