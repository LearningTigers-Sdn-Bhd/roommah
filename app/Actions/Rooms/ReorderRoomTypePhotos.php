<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class ReorderRoomTypePhotos
{
    /**
     * Set the photo order; the first photo is the cover. The ids must be exactly this
     * room type's photos.
     *
     * @param  list<int>  $orderedIds
     */
    public function __invoke(User $actor, RoomType $roomType, array $orderedIds): void
    {
        DB::transaction(function () use ($actor, $roomType, $orderedIds): void {
            $locked = RoomType::query()->lockForUpdate()->findOrFail($roomType->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before reordering photos.', ['name' => $locked->name]),
                    'room_type_archived',
                );
            }

            $current = $locked->getMedia(RoomType::PHOTOS)->pluck('id')->all();

            if (count($orderedIds) !== count($current) || array_diff($orderedIds, $current) !== [] || array_diff($current, $orderedIds) !== []) {
                throw ActionRefused::because(
                    __('The photo list changed. Reload the page and try again.'),
                    'invalid_photo_order',
                );
            }

            if ($current === $orderedIds) {
                return;
            }

            Media::setNewOrder($orderedIds);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_type.updated')
                ->withProperties(['property_id' => $locked->property_id, 'changed' => ['photo_order']])
                ->tap(fn ($activity) => $activity->property_id = $locked->property_id)
                ->log('Room type photos reordered');
        });
    }
}
