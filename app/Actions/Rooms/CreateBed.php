<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class CreateBed
{
    /**
     * Add a bed at the end of an active dorm room. A room sold as a whole, or an archived room,
     * cannot take one.
     *
     * @param  array<string, mixed>  $attributes  Validated bed fields.
     */
    public function __invoke(Property $property, User $actor, Room $room, array $attributes): Bed
    {
        try {
            return DB::transaction(function () use ($property, $actor, $room, $attributes): Bed {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);

                $locked = Room::query()
                    ->where('property_id', $property->id)
                    ->lockForUpdate()
                    ->findOrFail($room->id);

                $this->checkRoom($locked);

                $bed = new Bed($attributes);
                $bed->room_id = $locked->id;
                $bed->position = ((int) Bed::query()->where('room_id', $locked->id)->max('position')) + 1;
                $bed->save();

                $bed->status()->create(['status' => HousekeepingStatus::Clean]);

                activity()
                    ->performedOn($bed)
                    ->causedBy($actor)
                    ->event('bed.created')
                    ->withProperties(['property_id' => $property->id, 'room_id' => $locked->id, 'label' => $bed->label])
                    ->tap(static fn ($activity) => $activity->property_id = $property->id)
                    ->log('Bed created');

                $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
                event(new RoomInventoryChanged($property->id, $today->toDateString(), $today->addDays(499)->toDateString(), $locked->room_type_id));

                return $bed;
            });
        } catch (QueryException $exception) {
            throw DuplicateBedLabel::from($exception);
        }
    }

    private function checkRoom(Room $room): void
    {
        if ($room->archived_at !== null) {
            throw ActionRefused::because(
                __('Room :number is archived. Restore it before adding beds.', ['number' => $room->number]),
                'room_archived',
            );
        }

        $roomType = $room->roomType;

        if (! $roomType->sellsBeds()) {
            throw ActionRefused::because(
                __('Room :number is in :type, which sells rooms. Add beds only in a room type that sells beds.', [
                    'number' => $room->number,
                    'type' => $roomType->name,
                ]),
                'room_type_sells_rooms',
            );
        }
    }
}
