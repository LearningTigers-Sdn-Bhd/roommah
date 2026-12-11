<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\ArchiveRoom;
use App\Actions\Rooms\RestoreRoom;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RoomArchiveController extends Controller
{
    public function archive(
        Request $request,
        Property $property,
        Room $room,
        ArchiveRoom $archiveRoom,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $archiveRoom($property, $actor, $room);

        Toast::success(__('Room :number archived.', ['number' => $room->number]));

        return $this->back($property);
    }

    public function restore(
        Request $request,
        Property $property,
        Room $room,
        RestoreRoom $restoreRoom,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $restoreRoom($property, $actor, $room);

        Toast::success(__('Room :number restored.', ['number' => $room->number]));

        return $this->back($property);
    }

    private function back(Property $property): RedirectResponse
    {
        return back(fallback: route('rooms.rooms.index', ['property' => $property->code]));
    }
}
