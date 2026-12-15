<?php

declare(strict_types=1);

namespace App\Http\Controllers\Housekeeping;

use App\Actions\Housekeeping\DeleteRoomCleaning;
use App\Actions\Housekeeping\FinishRoomCleaning;
use App\Actions\Housekeeping\SaveRoomCleaning;
use App\Actions\Housekeeping\StartRoomCleaning;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Housekeeping\SaveRoomCleaningRequest;
use App\Http\Requests\Housekeeping\StartRoomCleaningRequest;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Services\Staff\ActivePropertyStaff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RoomCleaningController extends Controller
{
    public function __construct(private readonly ActivePropertyStaff $staff) {}

    public function start(
        StartRoomCleaningRequest $request,
        Property $property,
        Room $room,
        StartRoomCleaning $startCleaning,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $requestedId = $request->validated('housekeeper_id');

        // Only staff with housekeeping.edit-times may pick another housekeeper; others clean as themselves.
        $housekeeper = $actor->can(PermissionEnum::HousekeepingEditTimes->value)
            ? $this->staff->find($property, (int) ($requestedId ?? $room->status?->assigned_to))
            : $actor;

        if ($housekeeper === null) {
            return response()->json(['error' => __('Staff member not found.'), 'code' => 'foreign_housekeeper'], 422);
        }

        $refusal = $startCleaning($actor, $room, $housekeeper);

        if ($refusal !== null) {
            return response()->json(['error' => $refusal->message(), 'code' => $refusal->value], 422);
        }

        return response()->json(['started' => true]);
    }

    public function finish(
        Request $request,
        Property $property,
        Room $room,
        FinishRoomCleaning $finishCleaning,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $refusal = $finishCleaning($actor, $room);

        if ($refusal !== null) {
            return response()->json(['error' => $refusal->message(), 'code' => $refusal->value], 422);
        }

        return response()->json(['finished' => true]);
    }

    public function store(
        SaveRoomCleaningRequest $request,
        Property $property,
        Room $room,
        SaveRoomCleaning $saveCleaning,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $housekeeper = $this->staff->find($property, (int) $request->validated('housekeeper_id'));

        if ($housekeeper === null) {
            return response()->json(['error' => __('Staff member not found.'), 'code' => 'foreign_housekeeper'], 422);
        }

        $refusal = $saveCleaning($actor, $room, $housekeeper, $request->startedAt(), $request->finishedAt());

        if ($refusal !== null) {
            return response()->json(['error' => $refusal->message(), 'code' => $refusal->value], 422);
        }

        return response()->json(['saved' => true]);
    }

    public function update(
        SaveRoomCleaningRequest $request,
        Property $property,
        Room $room,
        RoomCleaning $roomCleaning,
        SaveRoomCleaning $saveCleaning,
    ): JsonResponse {
        abort_unless($roomCleaning->room_id === $room->id, 404);

        /** @var User $actor */
        $actor = $request->user();
        $housekeeper = $this->staff->find($property, (int) $request->validated('housekeeper_id'));

        if ($housekeeper === null) {
            return response()->json(['error' => __('Staff member not found.'), 'code' => 'foreign_housekeeper'], 422);
        }

        $refusal = $saveCleaning($actor, $room, $housekeeper, $request->startedAt(), $request->finishedAt(), $roomCleaning);

        if ($refusal !== null) {
            return response()->json(['error' => $refusal->message(), 'code' => $refusal->value], 422);
        }

        return response()->json(['saved' => true]);
    }

    public function destroy(
        Request $request,
        Property $property,
        Room $room,
        RoomCleaning $roomCleaning,
        DeleteRoomCleaning $deleteCleaning,
    ): JsonResponse {
        abort_unless($roomCleaning->room_id === $room->id, 404);

        /** @var User $actor */
        $actor = $request->user();
        $deleteCleaning($actor, $roomCleaning);

        return response()->json(['deleted' => true]);
    }
}
