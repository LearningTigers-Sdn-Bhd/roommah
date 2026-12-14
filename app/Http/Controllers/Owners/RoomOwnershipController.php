<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\AssignRoomOwner;
use App\Actions\Owners\EndRoomOwnerContract;
use App\Actions\Owners\SetOwnershipShare;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owners\AssignRoomOwnerRequest;
use App\Http\Requests\Owners\EndRoomOwnerContractRequest;
use App\Http\Requests\Owners\OwnershipShareRequest;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class RoomOwnershipController extends Controller
{
    public function store(AssignRoomOwnerRequest $request, Property $property, UnitOwner $unitOwner, AssignRoomOwner $assign): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $room = Room::query()->where('property_id', $property->id)->findOrFail($request->integer('room_id'));

        $assign($property, $actor, $unitOwner, $room, $request->startsOn(), (string) $request->validated('owner_share_percent'), $request->endsOn());

        Toast::success(__('Unit assigned to :name.', ['name' => $unitOwner->name]));

        return to_route('settings.unit-owners.index', ['property' => $property->code]);
    }

    public function end(EndRoomOwnerContractRequest $request, Property $property, UnitOwner $unitOwner, RoomOwnerContract $contract, EndRoomOwnerContract $end): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $end($actor, $contract, $request->endsOn());

        Toast::success(__('Ownership ended.'));

        return to_route('settings.unit-owners.index', ['property' => $property->code]);
    }

    public function share(OwnershipShareRequest $request, Property $property, UnitOwner $unitOwner, RoomOwnerContract $contract, SetOwnershipShare $setShare): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $setShare($actor, $contract, (string) $request->validated('owner_share_percent'))
            ? Toast::success(__('Share saved.'))
            : Toast::info(__('Nothing changed.'));

        return to_route('settings.unit-owners.index', ['property' => $property->code]);
    }
}
