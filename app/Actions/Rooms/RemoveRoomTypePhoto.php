<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class RemoveRoomTypePhoto
{
    /**
     * Delete one photo of this room type. A photo of another type is not found here.
     */
    public function __invoke(User $actor, RoomType $roomType, int $mediaId): void
    {
        DB::transaction(function () use ($actor, $roomType, $mediaId): void {
            $locked = RoomType::query()->lockForUpdate()->findOrFail($roomType->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before removing photos.', ['name' => $locked->name]),
                    'room_type_archived',
                );
            }

            $photo = $locked->getMedia(RoomType::PHOTOS)->firstWhere('id', $mediaId);

            if (! $photo instanceof Media) {
                throw ActionRefused::because(
                    __('That photo does not belong to this room type. Reload the page and try again.'),
                    'photo_not_found',
                    404,
                );
            }

            $photo->delete();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_type.updated')
                ->withProperties(['property_id' => $locked->property_id, 'changed' => ['photos'], 'removed' => 1])
                ->tap(fn ($activity) => $activity->property_id = $locked->property_id)
                ->log('Room type photo removed');
        });
    }
}
