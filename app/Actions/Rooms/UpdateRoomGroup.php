<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\RoomGroup;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class UpdateRoomGroup
{
    /**
     * Rename a room group. A save without a change writes no activity log.
     *
     * @param  array<string, mixed>  $attributes  Validated room group fields.
     */
    public function __invoke(Property $property, User $actor, RoomGroup $group, array $attributes): bool
    {
        try {
            return DB::transaction(function () use ($property, $actor, $group, $attributes): bool {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);

                $locked = RoomGroup::query()
                    ->where('property_id', $property->id)
                    ->lockForUpdate()
                    ->findOrFail($group->id);

                $locked->fill($attributes);
                $changes = $locked->getDirty();

                if ($changes === []) {
                    return false;
                }

                $locked->save();

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('room_group.updated')
                    ->withProperties(['property_id' => $property->id, 'changed' => array_keys($changes)])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Room group renamed');

                return true;
            });
        } catch (QueryException $exception) {
            throw DuplicateRoomGroupName::from($exception);
        }
    }
}
