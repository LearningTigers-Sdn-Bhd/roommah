<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class UpdateBed
{
    /**
     * Rename an active bed. A save without a change writes no activity log.
     *
     * @param  array<string, mixed>  $attributes  Validated bed fields.
     */
    public function __invoke(Property $property, User $actor, Room $room, Bed $bed, array $attributes): bool
    {
        try {
            return DB::transaction(function () use ($property, $actor, $room, $bed, $attributes): bool {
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
                        __('Bed :label is archived. Restore it before editing.', ['label' => $bed->label]),
                        'bed_archived',
                    );
                }

                $bed->fill($attributes);
                $changes = $bed->getDirty();

                if ($changes === []) {
                    return false;
                }

                $bed->save();

                activity()
                    ->performedOn($bed)
                    ->causedBy($actor)
                    ->event('bed.updated')
                    ->withProperties(['property_id' => $property->id, 'room_id' => $locked->id, 'changed' => array_keys($changes)])
                    ->tap(static fn ($activity) => $activity->property_id = $property->id)
                    ->log('Bed updated');

                return true;
            });
        } catch (QueryException $exception) {
            throw DuplicateBedLabel::from($exception);
        }
    }
}
