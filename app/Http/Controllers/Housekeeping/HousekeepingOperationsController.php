<?php

declare(strict_types=1);

namespace App\Http\Controllers\Housekeeping;

use App\Actions\Housekeeping\BulkUpdateRooms;
use App\Actions\Housekeeping\SetRoomRemark;
use App\Http\Controllers\Controller;
use App\Http\Requests\Housekeeping\BulkUpdateRoomsRequest;
use App\Http\Requests\Housekeeping\SetRoomFlagRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingPrintPdf;
use App\Services\Staff\ActivePropertyStaff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class HousekeepingOperationsController extends Controller
{
    public function setRemark(
        SetRoomFlagRequest $request,
        Property $property,
        Room $room,
        SetRoomRemark $setRemark,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $remark = $request->validated('remark');
        $setRemark($actor, $room, is_string($remark) ? $remark : null);

        return response()->json(['remark' => $room->status?->refresh()->remark]);
    }

    public function bulk(
        BulkUpdateRoomsRequest $request,
        Property $property,
        BulkUpdateRooms $bulkUpdate,
        ActivePropertyStaff $staff,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $assigneeId = $request->validated('assigned_to');
        $assignee = $assigneeId !== null ? $staff->find($property, (int) $assigneeId) : null;

        if ($assigneeId !== null && $assignee === null) {
            return response()->json(['error' => __('Staff member not found.'), 'code' => 'foreign_housekeeper'], 422);
        }

        $result = $bulkUpdate($actor, $property, $request->roomIds(), $request->bulkAction(), $assignee);

        return response()->json($result);
    }

    public function printSheet(
        Request $request,
        Property $property,
        HousekeepingPrintPdf $pdf,
    ): Response {
        /** @var User $viewer */
        $viewer = $request->user();
        $bytes = $pdf->render($property, $viewer);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="housekeeping-tasks.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
