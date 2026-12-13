<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Actions\FrontDesk\CheckInAllUnits;
use App\Actions\FrontDesk\CheckInAndCollect;
use App\Actions\FrontDesk\CheckInAndCollectResult;
use App\Actions\FrontDesk\CheckInEndedStay;
use App\Actions\FrontDesk\UndoCheckIn;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\CheckInAllRequest;
use App\Http\Requests\FrontDesk\CheckInUnitRequest;
use App\Http\Requests\FrontDesk\UnitUndoRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\CheckInAllPreview;
use App\Services\FrontDesk\FrontDeskRefusals;
use App\Services\FrontDesk\UndoCheckInPreview;
use App\Services\FrontDesk\UnitCheckInPreview;
use App\Services\Payments\PaymentRefusals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class UnitCheckInController extends Controller
{
    public function checkInPreview(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        UnitCheckInPreview $preview,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        return response()->json($preview->forUnit($unit, $user));
    }

    public function checkIn(
        CheckInUnitRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        CheckInAndCollect $checkInAndCollect,
        CheckInEndedStay $checkInEndedStay,
        FrontDeskRefusals $refusals,
        PaymentRefusals $paymentRefusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $choice = $request->endedStayChoice();

        $result = $choice === null
            ? $checkInAndCollect($user, $unit, $request->nationality(), $request->withoutCard(), $request->creditOverrideReason(), $request->collectNow())
            : $checkInEndedStay($user, $unit, $choice, $request->arrivedAt(), $request->nationality(), $request->withoutCard(), $request->creditOverrideReason(), $request->collectNow());

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->stay->isRefused()) {
            return back(fallback: $page)->withErrors(
                $refusals->unitErrors(
                    (string) $result->stay->refusal,
                    $result->stay->rooms,
                    $user->can(PermissionEnum::FrontDeskCheckInWithoutCard->value),
                ),
            );
        }

        if ($result->paymentRefusal !== null) {
            return back(fallback: $page)->withErrors(
                $paymentRefusals->errors($result->paymentRefusal),
            );
        }

        return back(fallback: $page)->with('status', __('Unit checked in.'));
    }

    public function checkInAllPreview(
        Request $request,
        Property $property,
        Reservation $reservation,
        CheckInAllPreview $preview,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        return response()->json($preview->forReservation($reservation, $user));
    }

    public function checkInAll(
        CheckInAllRequest $request,
        Property $property,
        Reservation $reservation,
        CheckInAllUnits $checkInAllUnits,
        FrontDeskRefusals $refusals,
        PaymentRefusals $paymentRefusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $results = $checkInAllUnits(
            $user,
            $reservation,
            $request->unitIds(),
            $request->withoutCard(),
            $request->endedStayChoice(),
            $request->arrivedAt(),
            $request->collectNow(),
        );

        $refused = array_filter($results, static fn (CheckInAndCollectResult $result): bool => $result->isRefused());
        $done = count($results) - count($refused);
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($refused === []) {
            return back(fallback: $page)->with('status', trans_choice(':count unit checked in.|:count units checked in.', $done));
        }

        $canOverrideCard = $user->can(PermissionEnum::FrontDeskCheckInWithoutCard->value);
        $errors = [];

        foreach ($refused as $unitId => $result) {
            $errors['units.'.$unitId] = $result->stay->isRefused()
                ? array_values($refusals->unitErrors((string) $result->stay->refusal, $result->stay->rooms, $canOverrideCard))[0]
                : __('The payment was refused: :reason', ['reason' => $paymentRefusals->message((string) $result->paymentRefusal)]);
        }

        return back(fallback: $page)->withErrors($errors);
    }

    public function undoCheckInPreview(
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        UndoCheckInPreview $preview,
    ): JsonResponse {
        return response()->json($preview->forUnit($unit));
    }

    public function undoCheckIn(
        UnitUndoRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        UndoCheckIn $undoCheckIn,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $undoCheckIn($user, $unit, $request->reason());
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors(
                $refusals->unitErrors((string) $result->refusal, $result->rooms),
            );
        }

        return back(fallback: $page)->with('status', __('Check-in undone.'));
    }
}
