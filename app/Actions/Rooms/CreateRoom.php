<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class CreateRoom
{
    public function __construct(
        private readonly LockRoomType $lockRoomType,
    ) {}

    /**
     * Add a room at the end of the list. The room type must be active and belong to the
     * property; the database refuses anything else too.
     *
     * @param  array<string, mixed>  $attributes  Validated room fields.
     */
    public function __invoke(Property $property, User $actor, array $attributes): Room
    {
        try {
            return DB::transaction(function () use ($property, $actor, $attributes): Room {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);
                $roomType = ($this->lockRoomType)((int) $attributes['room_type_id'], $property->id);

                $this->checkType($roomType);

                $position = (int) Room::query()->where('property_id', $property->id)->max('position') + 1;

                $room = new Room($attributes);
                $room->property_id = $property->id;
                $room->position = $position;
                $room->save();

                $room->status()->create(['status' => HousekeepingStatus::Clean]);

                activity()
                    ->performedOn($room)
                    ->causedBy($actor)
                    ->event('room.created')
                    ->withProperties(['property_id' => $property->id, 'number' => $room->number])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Room created');

                $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
                event(new RoomInventoryChanged($property->id, $today->toDateString(), $today->addDays(499)->toDateString(), $room->room_type_id));

                return $room;
            });
        } catch (QueryException $exception) {
            throw DuplicateRoomNumber::from($exception);
        }
    }

    private function checkType(?RoomType $roomType): void
    {
        if ($roomType === null) {
            throw ActionRefused::because(
                __('That room type is not yours. Reload the page and pick a room type of this property.'),
                'room_type_not_found',
                404,
            );
        }

        if ($roomType->archived_at !== null) {
            throw ActionRefused::because(
                __(':name is archived. Choose an active room type.', ['name' => $roomType->name]),
                'room_type_archived',
            );
        }
    }
}
