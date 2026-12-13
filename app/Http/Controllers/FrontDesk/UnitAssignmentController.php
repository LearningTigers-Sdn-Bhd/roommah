<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Actions\FrontDesk\AutoAssignRooms;
use App\Actions\Reservations\AssignBed;
use App\Actions\Reservations\AssignmentResult;
use App\Actions\Reservations\AssignRoom;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\AssignUnitRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Services\Reservations\ReservationRefusals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class UnitAssignmentController extends Controller
{
    public function assign(
        AssignUnitRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        AssignRoom $assignRoom,
        AssignBed $assignBed,
        ReservationRefusals $refusals,
    ): RedirectResponse {
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($request->roomId() !== null) {
            $room = Room::query()->where('property_id', $property->id)->find($request->roomId());
            $result = $room === null
                ? AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_NOT_FOUND)
                : $assignRoom($request->user(), $unit, $room);
        } else {
            $bed = Bed::query()
                ->whereHas('room', static fn ($rooms) => $rooms->where('property_id', $property->id))
                ->find($request->bedId());
            $result = $bed === null
                ? AssignmentResult::refused(AssignmentResult::REFUSAL_BED_NOT_FOUND)
                : $assignBed($request->user(), $unit, $bed);
        }

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors([
                'assignment' => $refusals->message((string) $result->refusal),
            ]);
        }

        return back(fallback: $page)->with('status', __('Room or bed assigned.'));
    }

    public function autoAssign(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        AutoAssignRooms $autoAssignRooms,
        ReservationRefusals $refusals,
    ): RedirectResponse {
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
        $result = $autoAssignRooms($request->user(), $unit);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors([
                'assignment' => $refusals->message((string) $result->refusal),
            ]);
        }

        return back(fallback: $page)->with('status', __('Room or bed auto-assigned.'));
    }
}
