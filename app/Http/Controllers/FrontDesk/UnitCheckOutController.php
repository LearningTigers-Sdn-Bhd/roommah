<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Actions\FrontDesk\CheckOutAndRefund;
use App\Actions\FrontDesk\CheckOutAsDayUse;
use App\Actions\FrontDesk\EarlyCheckOut;
use App\Actions\FrontDesk\UndoCheckOut;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\CheckOutAsDayUseRequest;
use App\Http\Requests\FrontDesk\CheckOutUnitRequest;
use App\Http\Requests\FrontDesk\UnitUndoRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\CheckOutAsDayUseQuote;
use App\Services\FrontDesk\FrontDeskRefusals;
use App\Services\FrontDesk\UndoCheckOutPreview;
use App\Services\FrontDesk\UnitCheckOutPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class UnitCheckOutController extends Controller
{
    public function checkOutPreview(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        UnitCheckOutPreview $preview,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        return response()->json($preview->forUnit($unit, $user, $request->boolean('left_yesterday')));
    }

    public function checkOut(
        CheckOutUnitRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        CheckOutAndRefund $checkOutAndRefund,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $checkOutAndRefund(
            $user,
            $unit,
            $request->refundAmount(),
            $request->collectBalance(),
            $request->idempotencyKey(),
            $request->damage(),
            $request->expectedFingerprint(),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors(
                $refusals->unitErrors((string) $result->refusal, $result->rooms),
            );
        }

        return back(fallback: $page)->with('status', __('Unit checked out.'));
    }

    public function earlyCheckOut(
        CheckOutUnitRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        EarlyCheckOut $earlyCheckOut,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $earlyCheckOut(
            $user,
            $unit,
            $request->doNotCharge(),
            $request->reason(),
            $request->expectedFee(),
            $request->refundAmount(),
            $request->collectBalance(),
            $request->idempotencyKey(),
            $request->leftYesterday(),
            $request->damage(),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors(
                $refusals->unitErrors((string) $result->refusal, $result->rooms),
            );
        }

        return back(fallback: $page)->with('status', __('Unit checked out early.'));
    }

    public function checkOutAsDayUsePreview(
        CheckOutAsDayUseRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        CheckOutAsDayUseQuote $quote,
    ): JsonResponse {
        return response()->json($quote->quote(
            $unit,
            $request->start(),
            $request->end(),
            $request->amount(),
            $request->ratePlanId(),
            $request->noPlan(),
        ));
    }

    public function checkOutAsDayUse(
        CheckOutAsDayUseRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        CheckOutAsDayUse $checkOutAsDayUse,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $checkOutAsDayUse(
            $user,
            $unit,
            $request->start(),
            $request->end(),
            $request->amount(),
            $request->reason(),
            $request->refundAmount(),
            $request->collectBalance(),
            $request->idempotencyKey(),
            $request->damage(),
            $request->ratePlanId(),
            $request->noPlan(),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors(
                $refusals->unitErrors((string) $result->refusal, $result->rooms),
            );
        }

        return back(fallback: $page)->with('status', __('Unit checked out as day use.'));
    }

    public function undoCheckOutPreview(
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        UndoCheckOutPreview $preview,
    ): JsonResponse {
        return response()->json($preview->forUnit($unit));
    }

    public function undoCheckOut(
        UnitUndoRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        UndoCheckOut $undoCheckOut,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $undoCheckOut($user, $unit, $request->reason());
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors(
                $refusals->unitErrors((string) $result->refusal, $result->rooms),
            );
        }

        return back(fallback: $page)->with('status', __('Check-out undone.'));
    }
}
