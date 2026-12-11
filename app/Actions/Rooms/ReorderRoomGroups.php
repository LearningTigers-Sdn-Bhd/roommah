<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\RoomGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReorderRoomGroups
{
    /**
     * Set the display order of the property's groups. The ids must be exactly its groups.
     *
     * @param  list<int>  $orderedIds
     */
    public function __invoke(Property $property, User $actor, array $orderedIds): void
    {
        DB::transaction(function () use ($property, $actor, $orderedIds): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $current = RoomGroup::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->orderBy('position')
                ->orderBy('id')
                ->pluck('id')
                ->map(intval(...))
                ->all();

            if (count($orderedIds) !== count($current) || array_diff($orderedIds, $current) !== []) {
                throw ActionRefused::because(
                    __('The room group list changed. Reload the page and try again.'),
                    'room_group_order_changed',
                );
            }

            if ($current === $orderedIds) {
                return;
            }

            foreach ($orderedIds as $index => $id) {
                RoomGroup::query()->whereKey($id)->update(['position' => $index + 1]);
            }

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('room_group.reordered')
                ->withProperties(['property_id' => $property->id, 'order' => $orderedIds])
                ->tap(fn ($activity) => $activity->property_id = $property->id)
                ->log('Room groups reordered');
        });
    }
}
