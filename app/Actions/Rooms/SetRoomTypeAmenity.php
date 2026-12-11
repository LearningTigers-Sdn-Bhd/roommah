<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Platform\AmenityType;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Amenity;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetRoomTypeAmenity
{
    /**
     * Turn one amenity on or off for the room type. The amenity must be a Room amenity,
     * a retired one can only be turned off, and an archived room type refuses every change.
     * Asking for the state it already has writes nothing and logs nothing.
     */
    public function __invoke(User $actor, RoomType $roomType, int $amenityId, bool $on): bool
    {
        return DB::transaction(function () use ($actor, $roomType, $amenityId, $on): bool {
            $locked = RoomType::query()->lockForUpdate()->findOrFail($roomType->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before changing amenities.', ['name' => $locked->name]),
                    'room_type_archived',
                );
            }

            $amenity = Amenity::query()->ofType(AmenityType::Room)->lockForUpdate()->find($amenityId);

            if (! $amenity instanceof Amenity) {
                throw ActionRefused::because(
                    __('That amenity is not offered for room types. Reload the page and choose another.'),
                    'amenity_not_available',
                );
            }

            if ($locked->amenities()->whereKey($amenity->id)->exists() === $on) {
                return false;
            }

            if ($on && ! $amenity->active) {
                throw ActionRefused::because(
                    __(':name is no longer offered. Leave it off, or choose another amenity.', ['name' => $amenity->name]),
                    'amenity_retired',
                );
            }

            $on
                ? $locked->amenities()->attach($amenity->id)
                : $locked->amenities()->detach($amenity->id);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_type.amenities_changed')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'added' => $on ? [$amenity->id] : [],
                    'removed' => $on ? [] : [$amenity->id],
                ])
                ->tap(fn ($activity) => $activity->property_id = $locked->property_id)
                ->log('Room type amenities changed');

            return true;
        });
    }
}
