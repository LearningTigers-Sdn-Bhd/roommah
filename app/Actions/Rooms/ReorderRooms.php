<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReorderRooms
{
    /**
     * Set the display order of the property's active rooms. The ids must be exactly the active
     * rooms, each once. Archived rooms keep their place after them.
     *
     * @param  list<int>  $orderedIds
     */
    public function __invoke(Property $property, User $actor, array $orderedIds): void
    {
        DB::transaction(function () use ($property, $actor, $orderedIds): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            // Lock on the rows alone: PostgreSQL refuses FOR UPDATE once a scope adds another relation.
            Room::query()
                ->where('property_id', $property->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $active = Room::query()
                ->where('property_id', $property->id)
                ->active()
                ->ordered()
                ->pluck('id')
                ->map(intval(...))
                ->all();

            if (count($orderedIds) !== count($active) || array_diff($orderedIds, $active) !== [] || array_diff($active, $orderedIds) !== []) {
                throw ActionRefused::because(
                    __('The room list changed. Reload the page and try again.'),
                    'room_order_changed',
                );
            }

            if ($active === $orderedIds) {
                return;
            }

            foreach ($orderedIds as $index => $id) {
                Room::query()->whereKey($id)->update(['position' => $index + 1]);
            }

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('room.reordered')
                ->withProperties(['property_id' => $property->id, 'order' => $orderedIds])
                ->tap(fn ($activity) => $activity->property_id = $property->id)
                ->log('Rooms reordered');
        });
    }
}
