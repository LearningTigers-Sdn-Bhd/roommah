<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Actions\FrontDesk\CancelUnitAndRefund;
use App\Actions\FrontDesk\CancelUnits;
use App\Actions\FrontDesk\MarkNoShow;
use App\Actions\FrontDesk\ReinstateUnit;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\UnitPolicyActionRequest;
use App\Http\Requests\FrontDesk\UnitUndoRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\FrontDeskRefusals;
use Illuminate\Http\RedirectResponse;

final class UnitCancellationController extends Controller
{
    public function cancel(
        UnitPolicyActionRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        CancelUnitAndRefund $cancelUnitAndRefund,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $cancelUnitAndRefund(
            $user,
            $unit,
            $user->can(PermissionEnum::PaymentRefund->value),
            $request->doNotCharge(),
            $request->reason(),
            $request->expectedFee(),
            $request->removeAddOns(),
            $request->refundAmount(),
            $request->idempotencyKey(),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal));
        }

        return back(fallback: $page)->with('status', __('Unit cancelled.'));
    }

    public function cancelAll(
        UnitPolicyActionRequest $request,
        Property $property,
        Reservation $reservation,
        CancelUnits $cancelUnits,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        $result = $cancelUnits(
            $request->user(),
            $reservation,
            $request->unitIds(),
            $request->doNotCharge(),
            $request->reason(),
            $request->removeAddOns(),
            $request->expectedFees(),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal));
        }

        return back(fallback: $page)->with('status', __('Selected units cancelled.'));
    }

    public function noShow(
        UnitPolicyActionRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        MarkNoShow $markNoShow,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        $result = $markNoShow(
            $request->user(),
            $unit,
            $request->doNotCharge(),
            $request->reason(),
            $request->expectedFee(),
            $request->removeAddOns(),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal));
        }

        return back(fallback: $page)->with('status', __('Unit marked as no-show.'));
    }

    public function reinstate(
        UnitUndoRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        ReinstateUnit $reinstateUnit,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $reinstateUnit($user, $unit, $request->reason());
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal));
        }

        return back(fallback: $page)->with('status', __('Unit reinstated.'));
    }
}
