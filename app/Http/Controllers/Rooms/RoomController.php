<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\CreateRoom;
use App\Actions\Rooms\UpdateRoom;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\RoomRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class RoomController extends Controller
{
    public function store(RoomRequest $request, Property $property, CreateRoom $createRoom): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $room = $createRoom($property, $actor, $request->validated());

        Toast::success(__('Room :number created.', ['number' => $room->number]));

        return $this->back($property);
    }

    public function update(RoomRequest $request, Property $property, Room $room, UpdateRoom $updateRoom): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $updateRoom($actor, $room, $request->validated());

        Toast::success(__('Room :number saved.', ['number' => $room->refresh()->number]));

        return $this->back($property);
    }

    private function back(Property $property): RedirectResponse
    {
        return back(fallback: route('rooms.rooms.index', ['property' => $property->code]));
    }
}
