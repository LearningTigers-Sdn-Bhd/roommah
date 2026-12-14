<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Rooms\CreateRoom;
use App\Actions\Rooms\CreateRoomType;
use App\Actions\Rooms\UpdateRoom;
use App\Actions\Rooms\UpdateRoomType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Rooms\RoomController;
use App\Http\Controllers\Rooms\RoomTypeController;
use App\Http\Requests\Rooms\RoomRequest;
use App\Http\Requests\Rooms\RoomTypeRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Illuminate\Http\RedirectResponse;

final class InventorySetupController extends Controller
{
    public function createRoomType(
        RoomTypeRequest $request,
        Property $property,
        CreateRoomType $action,
        RoomTypeController $settings,
    ): RedirectResponse {
        return $settings->store($request, $property, $action);
    }

    public function updateRoomType(
        RoomTypeRequest $request,
        Property $property,
        RoomType $roomType,
        UpdateRoomType $action,
        RoomTypeController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $roomType, $action);
    }

    public function createRoom(
        RoomRequest $request,
        Property $property,
        CreateRoom $action,
        RoomController $settings,
    ): RedirectResponse {
        return $settings->store($request, $property, $action);
    }

    public function updateRoom(
        RoomRequest $request,
        Property $property,
        Room $room,
        UpdateRoom $action,
        RoomController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $room, $action);
    }
}
