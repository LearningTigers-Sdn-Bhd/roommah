<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\GenerateRooms;
use App\Data\Rooms\GeneratedRoomData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\GenerateRoomsRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Rooms\RoomNumberAvailability;
use App\Services\Rooms\RoomNumberGenerator;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class RoomGeneratorController extends Controller
{
    /**
     * The numbers a run would create, with the ones already taken marked. Writes nothing.
     */
    public function preview(
        GenerateRoomsRequest $request,
        Property $property,
        RoomNumberGenerator $generator,
        RoomNumberAvailability $availability,
    ): JsonResponse {
        $plan = $generator->generate($request->mode(), $request->generatorInput());
        $taken = array_map(mb_strtolower(...), $availability->taken($property, array_column($plan, 'number')));

        return response()->json([
            'rooms' => array_map(
                static fn (array $entry): GeneratedRoomData => GeneratedRoomData::fromPlanEntry(
                    $entry,
                    in_array(mb_strtolower($entry['number']), $taken, true),
                ),
                $plan,
            ),
        ]);
    }

    public function store(
        GenerateRoomsRequest $request,
        Property $property,
        RoomNumberGenerator $generator,
        GenerateRooms $generateRooms,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $plan = $generator->generate($request->mode(), $request->generatorInput());

        $roomType = $property->roomTypes()->findOrFail($request->integer('room_type_id'));

        $group = $request->input('room_group_id') === null
            ? null
            : $property->roomGroups()->findOrFail($request->integer('room_group_id'));

        $created = $generateRooms($property, $actor, $roomType, $group, $plan);

        Toast::success(trans_choice('{1} :count room created.|[2,*] :count rooms created.', $created, ['count' => $created]));

        return back(fallback: route('rooms.rooms.index', ['property' => $property->code]));
    }
}
