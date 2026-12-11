<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\CreateRoomGroup;
use App\Actions\Rooms\DeleteRoomGroup;
use App\Actions\Rooms\ReorderRoomGroups;
use App\Actions\Rooms\UpdateRoomGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\ReorderRoomGroupsRequest;
use App\Http\Requests\Rooms\RoomGroupRequest;
use App\Models\Property\Property;
use App\Models\Rooms\RoomGroup;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RoomGroupController extends Controller
{
    public function store(RoomGroupRequest $request, Property $property, CreateRoomGroup $createRoomGroup): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $group = $createRoomGroup($property, $actor, $request->validated());

        Toast::success(__(':name created.', ['name' => $group->name]));

        return $this->back($property);
    }

    public function update(
        RoomGroupRequest $request,
        Property $property,
        RoomGroup $roomGroup,
        UpdateRoomGroup $updateRoomGroup,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $updateRoomGroup($property, $actor, $roomGroup, $request->validated());

        Toast::success(__(':name saved.', ['name' => $roomGroup->refresh()->name]));

        return $this->back($property);
    }

    public function reorder(
        ReorderRoomGroupsRequest $request,
        Property $property,
        ReorderRoomGroups $reorderRoomGroups,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $reorderRoomGroups($property, $actor, $request->orderedIds());

        Toast::success(__('Room group order saved.'));

        return $this->back($property);
    }

    public function destroy(
        Request $request,
        Property $property,
        RoomGroup $roomGroup,
        DeleteRoomGroup $deleteRoomGroup,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $deleteRoomGroup($property, $actor, $roomGroup);

        Toast::success(__(':name deleted.', ['name' => $roomGroup->name]));

        return $this->back($property);
    }

    private function back(Property $property): RedirectResponse
    {
        return back(fallback: route('rooms.rooms.index', ['property' => $property->code]));
    }
}
