<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\ReorderRooms;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\ReorderRoomsRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class RoomOrderController extends Controller
{
    public function __invoke(
        ReorderRoomsRequest $request,
        Property $property,
        ReorderRooms $reorderRooms,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $reorderRooms($property, $actor, $request->orderedIds());

        Toast::success(__('Room order saved.'));

        return to_route('rooms.rooms.index', ['property' => $property->code]);
    }
}
