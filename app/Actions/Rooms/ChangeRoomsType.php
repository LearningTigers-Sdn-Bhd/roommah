<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Data\Rooms\RoomBulkResultData;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Rooms\RoomTypeChangeGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ChangeRoomsType
{
    public function __construct(
        private readonly LockRoomType $lockRoomType,
        private readonly UpdateRoom $updateRoom,
        private readonly RoomTypeChangeGuard $guard,
    ) {}

    /**
     * Move each room into one active room type. It is not one transaction: each room is locked and
     * checked on its own, so a refused room is listed and the others still change. A room already
     * of the type is skipped silently.
     *
     * @param  Collection<int, Room>  $rooms
     */
    public function __invoke(Property $property, User $actor, Collection $rooms, RoomType $roomType): RoomBulkResultData
    {
        $done = 0;
        $refused = [];

        foreach ($rooms as $room) {
            try {
                $changed = DB::transaction(function () use ($property, $actor, $roomType, $room): bool {
                    Property::query()->lockForUpdate()->findOrFail($property->id);
                    $type = ($this->lockRoomType)($roomType->id, $property->id);

                    if ($type === null || $type->archived_at !== null) {
                        throw ActionRefused::because(
                            __('That room type is archived or not yours. Choose an active room type.'),
                            'room_type_not_available',
                        );
                    }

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

                    if ($locked->room_type_id === $type->id) {
                        return false;
                    }

                    $refusal = $this->guard->refusal($locked, $type);

                    if ($refusal !== null) {
                        throw ActionRefused::because($refusal, 'room_has_beds');
                    }

                    return ($this->updateRoom)($actor, $locked, ['room_type_id' => $type->id]);
                });

                if ($changed) {
                    $done++;
                }
            } catch (ActionRefused $exception) {
                $refused[] = $exception->getMessage();
            }
        }

        return new RoomBulkResultData($done, $refused);
    }
}
