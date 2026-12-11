<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteRoomGroup
{
    /**
     * Delete a group that has no active rooms. Its archived rooms stay and lose only the group.
     */
    public function __invoke(Property $property, User $actor, RoomGroup $group): void
    {
        DB::transaction(function () use ($property, $actor, $group): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $locked = RoomGroup::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($group->id);

            if (Room::query()->where('room_group_id', $locked->id)->active()->exists()) {
                throw ActionRefused::because(
                    __(':name still has active rooms. Move them to another group or archive them first.', ['name' => $locked->name]),
                    'room_group_has_rooms',
                );
            }

            $locked->delete();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_group.deleted')
                ->withProperties(['property_id' => $property->id, 'name' => $locked->name])
                ->tap(fn ($activity) => $activity->property_id = $property->id)
                ->log('Room group deleted');
        });
    }
}
