<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Rooms\Contracts\RoomTypeArchiveGuard;
use Illuminate\Support\Facades\DB;

final class ArchiveRoomType
{
    public function __construct(private RoomTypeArchiveGuard $channelGuard) {}

    /**
     * Hide a room type from new work. Existing records keep pointing at it.
     */
    public function __invoke(Property $property, User $actor, RoomType $roomType): void
    {
        DB::transaction(function () use ($property, $actor, $roomType): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);
            $locked = RoomType::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($roomType->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is already archived.', ['name' => $locked->name]),
                    'room_type_already_archived',
                );
            }

            $channelMessage = $this->channelGuard->roomTypeBlocker($locked);

            if ($channelMessage !== null) {
                throw ActionRefused::because($channelMessage, 'room_type_on_channel');
            }

            $locked->forceFill(['archived_at' => now()])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_type.archived')
                ->withProperties(['property_id' => $property->id, 'name' => $locked->name])
                ->tap(fn ($activity) => $activity->property_id = $property->id)
                ->log('Room type archived');
        });
    }
}
