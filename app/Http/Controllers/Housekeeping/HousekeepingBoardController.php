<?php

declare(strict_types=1);

namespace App\Http\Controllers\Housekeeping;

use App\Actions\Housekeeping\AssignHousekeeper;
use App\Actions\Housekeeping\SetDoNotDisturb;
use App\Actions\Housekeeping\SetNeedsMaintenance;
use App\Actions\Housekeeping\SetRoomPriority;
use App\Actions\Housekeeping\UpdateBedStatus;
use App\Actions\Housekeeping\UpdateHousekeepingRoomStatus;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Housekeeping\AssignHousekeeperRequest;
use App\Http\Requests\Housekeeping\SetRoomFlagRequest;
use App\Http\Requests\Housekeeping\UpdateHousekeepingStatusRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingBoardBuilder;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\Staff\ActivePropertyStaff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HousekeepingBoardController extends Controller
{
    public function index(
        Request $request,
        Property $property,
        HousekeepingBoardBuilder $boardBuilder,
        ActivePropertyStaff $staff,
    ): Response {
        /** @var User $viewer */
        $viewer = $request->user();

        return Inertia::render('housekeeping/index', [
            'board' => $boardBuilder->build($property, $viewer),
            'staff' => $staff->optionsFor($property),
            'canUpdate' => $viewer->can(PermissionEnum::HousekeepingUpdate->value),
            'canInspect' => $viewer->can(PermissionEnum::HousekeepingInspect->value),
            'canEditTimes' => $viewer->can(PermissionEnum::HousekeepingEditTimes->value),
        ]);
    }

    public function updateStatus(
        UpdateHousekeepingStatusRequest $request,
        Property $property,
        Room $room,
        UpdateHousekeepingRoomStatus $updateStatus,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $refusal = $updateStatus($actor, $room, $request->status());

        if ($refusal !== null) {
            return response()->json(['error' => $refusal->message(), 'code' => $refusal->value], 422);
        }

        return response()->json(['status' => $request->status()->value]);
    }

    public function updateBedStatus(
        UpdateHousekeepingStatusRequest $request,
        Property $property,
        Room $room,
        Bed $bed,
        UpdateBedStatus $updateBedStatus,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $refusal = $updateBedStatus($actor, $bed, $request->status());

        if ($refusal !== null) {
            return response()->json(['error' => $refusal->message(), 'code' => $refusal->value], 422);
        }

        return response()->json(['status' => $request->status()->value]);
    }

    public function assign(
        AssignHousekeeperRequest $request,
        Property $property,
        Room $room,
        AssignHousekeeper $assign,
        ActivePropertyStaff $staff,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $assigneeId = $request->validated('assigned_to');
        $assignee = $assigneeId !== null ? $staff->find($property, (int) $assigneeId) : null;

        if ($assigneeId !== null && $assignee === null) {
            return response()->json(['error' => __('Staff member not found.'), 'code' => 'foreign_housekeeper'], 422);
        }

        $refusal = $assign($actor, $room, $assignee);

        if ($refusal !== null) {
            return response()->json(['error' => $refusal->message(), 'code' => $refusal->value], 422);
        }

        return response()->json(['assigned_to' => $assignee?->id]);
    }

    public function setPriority(
        SetRoomFlagRequest $request,
        Property $property,
        Room $room,
        SetRoomPriority $setPriority,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $value = (bool) $request->validated('value', false);
        $note = $request->validated('note');
        // Toggling the flag without a note keeps the one already written.
        $note = $request->has('note') ? (is_string($note) ? $note : null) : $room->status?->priority_note;
        $setPriority($actor, $room, $value, $note);

        return response()->json(['is_priority' => $value]);
    }

    public function setDoNotDisturb(
        SetRoomFlagRequest $request,
        Property $property,
        Room $room,
        HousekeepingDate $housekeepingDate,
        SetDoNotDisturb $setDnd,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $value = (bool) $request->validated('value', false);
        $setDnd($actor, $room, $value, $housekeepingDate->for($property));

        return response()->json(['do_not_disturb' => $value]);
    }

    public function setNeedsMaintenance(
        SetRoomFlagRequest $request,
        Property $property,
        Room $room,
        SetNeedsMaintenance $setMaintenance,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $value = (bool) $request->validated('value', false);
        $setMaintenance($actor, $room, $value);

        return response()->json(['needs_maintenance' => $value]);
    }
}
