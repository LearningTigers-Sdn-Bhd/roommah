<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Rooms\RoomTypeChangeGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class UpdateRoom
{
    public function __construct(
        private readonly LockRoomType $lockRoomType,
        private readonly RoomTypeChangeGuard $guard,
    ) {}

    /**
     * Save changes to an active room. A room may keep a type archived later, but a new type
     * must be active. Writes no activity log when nothing changed.
     *
     * @param  array<string, mixed>  $attributes  Validated room fields.
     */
    public function __invoke(User $actor, Room $room, array $attributes): bool
    {
        try {
            return DB::transaction(fn (): bool => $this->save($actor, $room, $attributes));
        } catch (QueryException $exception) {
            throw DuplicateRoomNumber::from($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function save(User $actor, Room $room, array $attributes): bool
    {
        // Property, room type, room, bed: the order every write in this module locks in.
        $property = Property::query()->with('settings')->lockForUpdate()->findOrFail($room->property_id);

        $typeId = (int) ($attributes['room_type_id'] ?? $room->room_type_id);
        $roomType = ($this->lockRoomType)($typeId, $room->property_id);

        $room = Room::query()->where('property_id', $room->property_id)->lockForUpdate()->findOrFail($room->id);

        if ($room->archived_at !== null) {
            throw ActionRefused::because(
                __('Room :number is archived. Restore it before editing.', ['number' => $room->number]),
                'room_archived',
            );
        }

        if ($typeId !== $room->room_type_id) {
            $roomType = $this->checkNewType($roomType);

            $refusal = $this->guard->refusal($room, $roomType, true);

            if ($refusal !== null) {
                throw ActionRefused::because($refusal, 'room_has_beds');
            }
        }

        $oldTypeId = $room->room_type_id;
        $room->fill($attributes);
        $changes = $room->getDirty();

        if ($changes === []) {
            return false;
        }

        $room->save();

        if (array_key_exists('room_type_id', $changes)) {
            $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
            $lastNight = $today->addDays(499)->toDateString();
            event(new RoomInventoryChanged($property->id, $today->toDateString(), $lastNight, $oldTypeId));
            event(new RoomInventoryChanged($property->id, $today->toDateString(), $lastNight, $room->room_type_id));
        }

        activity()
            ->performedOn($room)
            ->causedBy($actor)
            ->event('room.updated')
            ->withProperties(['property_id' => $room->property_id, 'changed' => array_keys($changes)])
            ->tap(fn ($activity) => $activity->property_id = $room->property_id)
            ->log('Room updated');

        return true;
    }

    private function checkNewType(?RoomType $roomType): RoomType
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

        return $roomType;
    }
}
