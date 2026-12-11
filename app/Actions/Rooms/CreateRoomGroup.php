<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\RoomGroup;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class CreateRoomGroup
{
    /**
     * Add a room group at the end of the list.
     *
     * @param  array<string, mixed>  $attributes  Validated room group fields.
     */
    public function __invoke(Property $property, User $actor, array $attributes): RoomGroup
    {
        try {
            return DB::transaction(function () use ($property, $actor, $attributes): RoomGroup {
                $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

                $group = new RoomGroup($attributes);
                $group->property_id = $locked->id;
                $group->position = ((int) RoomGroup::query()->where('property_id', $locked->id)->max('position')) + 1;
                $group->save();

                activity()
                    ->performedOn($group)
                    ->causedBy($actor)
                    ->event('room_group.created')
                    ->withProperties(['property_id' => $locked->id, 'name' => $group->name])
                    ->tap(fn ($activity) => $activity->property_id = $locked->id)
                    ->log('Room group created');

                return $group;
            });
        } catch (QueryException $exception) {
            throw DuplicateRoomGroupName::from($exception);
        }
    }
}
