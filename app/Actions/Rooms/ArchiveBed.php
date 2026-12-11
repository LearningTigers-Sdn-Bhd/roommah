<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ArchiveBed
{
    /**
     * Hide a bed from new work. Its label becomes free and records keep pointing at it.
     */
    public function __invoke(Property $property, User $actor, Room $room, Bed $bed): void
    {
        DB::transaction(function () use ($property, $actor, $room, $bed): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $locked = Room::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($room->id);

            $bed = Bed::query()
                ->where('room_id', $locked->id)
                ->lockForUpdate()
                ->findOrFail($bed->id);

            if ($bed->archived_at !== null) {
                throw ActionRefused::because(
                    __('Bed :label is already archived.', ['label' => $bed->label]),
                    'bed_already_archived',
                );
            }

            $bed->forceFill(['archived_at' => now()])->save();

            activity()
                ->performedOn($bed)
                ->causedBy($actor)
                ->event('bed.archived')
                ->withProperties(['property_id' => $property->id, 'room_id' => $locked->id, 'label' => $bed->label])
                ->tap(static fn ($activity) => $activity->property_id = $property->id)
                ->log('Bed archived');
        });
    }
}
