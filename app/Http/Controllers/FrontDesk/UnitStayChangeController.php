<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Actions\FrontDesk\ChangeGroupDates;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\FrontDesk\ExtendDepartureTime;
use App\Actions\FrontDesk\MoveUnit;
use App\Actions\FrontDesk\MoveUnitStay;
use App\Actions\FrontDesk\StayDatesResult;
use App\Actions\Reservations\AssignmentResult;
use App\Actions\Reservations\WithinCompanyCreditLimit;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\ChangeGroupDatesRequest;
use App\Http\Requests\FrontDesk\ChangeUnitDatesRequest;
use App\Http\Requests\FrontDesk\LateCheckOutRequest;
use App\Http\Requests\FrontDesk\MoveUnitRequest;
use App\Http\Requests\FrontDesk\MoveUnitStayRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Services\FrontDesk\FrontDeskRefusals;
use App\Services\FrontDesk\StayDateChangePlan;
use App\Services\Reservations\ReservationRefusals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class UnitStayChangeController extends Controller
{
    public function datesPreview(
        ChangeUnitDatesRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        StayDateChangePlan $planner,
    ): JsonResponse {
        return response()->json($planner->plan(
            $unit,
            $request->arrival(),
            $request->departure(),
            $request->restrictionOverrideReason(),
            allowArrivedEarlier: true,
        ));
    }

    public function changeDates(
        ChangeUnitDatesRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        ChangeUnitDates $changeUnitDates,
        WithinCompanyCreditLimit $withinCreditLimit,
        FrontDeskRefusals $refusals,
        ReservationRefusals $creditRefusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $withinCreditLimit(
            $user,
            $reservation,
            $request->validated('credit_override_reason'),
            'stay_dates_changed',
            static fn (): StayDatesResult => $changeUnitDates(
                $user,
                $unit,
                $request->arrival(),
                $request->departure(),
                $request->doNotCharge(),
                $request->reason(),
                $request->expectedFee(),
                $request->restrictionOverrideReason(),
                allowArrivedEarlier: true,
                expectedFingerprint: $request->expectedFingerprint(),
            ),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if (is_string($result)) {
            return back(fallback: $page)->withErrors($creditRefusals->errors($result, null, false));
        }

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal));
        }

        return back(fallback: $page)->with('status', __('Stay dates updated.'));
    }

    public function changeGroupDates(
        ChangeGroupDatesRequest $request,
        Property $property,
        Reservation $reservation,
        ChangeGroupDates $changeGroupDates,
        WithinCompanyCreditLimit $withinCreditLimit,
        FrontDeskRefusals $refusals,
        ReservationRefusals $creditRefusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $withinCreditLimit(
            $user,
            $reservation,
            $request->validated('credit_override_reason'),
            'group_dates_changed',
            fn (): object => $changeGroupDates(
                $user,
                $reservation,
                $request->unitIds(),
                $request->arrival(),
                $request->departure(),
                $request->restrictionOverrideReason(),
            ),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if (is_string($result)) {
            return back(fallback: $page)->withErrors($creditRefusals->errors($result, null, false));
        }

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal));
        }

        return back(fallback: $page)->with('status', __('Group stay dates updated.'));
    }

    public function move(
        MoveUnitRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        MoveUnit $moveUnit,
        ReservationRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $target = $this->resolveTarget($property, $request->roomId(), $request->bedId());
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($target === null) {
            return back(fallback: $page)->withErrors([
                'move' => $refusals->message($request->bedId() !== null ? AssignmentResult::REFUSAL_BED_NOT_FOUND : AssignmentResult::REFUSAL_ROOM_NOT_FOUND),
            ]);
        }

        $result = $moveUnit($user, $unit, $target, $request->fromNight(), $request->reason());

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors(['move' => $refusals->message((string) $result->refusal)]);
        }

        return back(fallback: $page)->with('status', __('Unit moved.'));
    }

    public function moveStay(
        MoveUnitStayRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        MoveUnitStay $moveUnitStay,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $target = $this->resolveTarget($property, $request->roomId(), $request->bedId());
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($target === null) {
            return back(fallback: $page)->withErrors($refusals->unitErrors(AssignmentResult::REFUSAL_ROOM_NOT_FOUND));
        }

        $result = $moveUnitStay(
            $user,
            $unit,
            $request->arrival(),
            $request->departure(),
            $target,
            $request->reason(),
            $request->restrictionOverrideReason(),
        );

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal));
        }

        return back(fallback: $page)->with('status', __('Stay moved.'));
    }

    public function lateCheckOut(
        LateCheckOutRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        ExtendDepartureTime $extendDepartureTime,
        FrontDeskRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $extendDepartureTime(
            $user,
            $unit,
            $request->newTime(),
            $request->doNotCharge(),
            $request->reason(),
            $request->expectedFee(),
        );

        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal));
        }

        return back(fallback: $page)->with('status', __('Departure time extended.'));
    }

    private function resolveTarget(Property $property, ?int $roomId, ?int $bedId): Room|Bed|null
    {
        if ($roomId !== null) {
            return Room::query()->where('property_id', $property->id)->find($roomId);
        }

        return Bed::query()
            ->whereHas('room', static fn ($q) => $q->where('property_id', $property->id))
            ->find($bedId);
    }
}
