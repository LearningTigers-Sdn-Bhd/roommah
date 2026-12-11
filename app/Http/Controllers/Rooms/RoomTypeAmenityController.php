<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\SetRoomTypeAmenity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\SetRoomTypeAmenityRequest;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class RoomTypeAmenityController extends Controller
{
    /**
     * A switch on the room type page saves one amenity at once.
     */
    public function update(
        SetRoomTypeAmenityRequest $request,
        Property $property,
        RoomType $roomType,
        SetRoomTypeAmenity $setRoomTypeAmenity,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $changed = $setRoomTypeAmenity(
            $actor,
            $roomType,
            $request->integer('amenity_id'),
            $request->boolean('active'),
        );

        if ($changed) {
            Toast::success(__('Amenity saved.'));
        }

        return back(fallback: route('rooms.room-types.edit', [
            'property' => $property->code,
            'roomType' => $roomType->id,
        ]));
    }
}
