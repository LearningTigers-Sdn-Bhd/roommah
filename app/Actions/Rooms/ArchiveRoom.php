<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ArchiveRoom
{
    /**
     * Hide a room from new work. Its beds are left alone and records keep pointing at it.
     */
    public function __invoke(Property $property, User $actor, Room $room): void
    {
        DB::transaction(function () use ($property, $actor, $room): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $locked = Room::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($room->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __('Room :number is already archived.', ['number' => $locked->number]),
                    'room_already_archived',
                );
            }

            $locked->forceFill(['archived_at' => now()])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room.archived')
                ->withProperties(['property_id' => $property->id, 'number' => $locked->number])
                ->tap(fn ($activity) => $activity->property_id = $property->id)
                ->log('Room archived');
        });
    }
}
