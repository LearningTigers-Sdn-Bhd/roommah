<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\ArchiveRooms;
use App\Actions\Rooms\ChangeRoomsType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\BulkRoomsRequest;
use App\Http\Requests\Rooms\ChangeRoomsTypeRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class RoomBulkController extends Controller
{
    /**
     * The ticked rooms move to one active room type. The rooms that pass the guards change and
     * the refused ones are listed.
     */
    public function changeType(
        ChangeRoomsTypeRequest $request,
        Property $property,
        ChangeRoomsType $changeRoomsType,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $result = $changeRoomsType($property, $actor, $request->rooms(), $request->roomType());

        Inertia::flash('toast', $result->toast('changed'));

        return back(fallback: route('rooms.rooms.index', ['property' => $property->code]));
    }

    /**
     * The ticked rooms are archived. A room already archived is listed and the others still
     * archive.
     */
    public function archiveMany(
        BulkRoomsRequest $request,
        Property $property,
        ArchiveRooms $archiveRooms,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $result = $archiveRooms($property, $actor, $request->rooms());

        Inertia::flash('toast', $result->toast('archived'));

        return back(fallback: route('rooms.rooms.index', ['property' => $property->code]));
    }
}
