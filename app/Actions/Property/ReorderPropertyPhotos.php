<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class ReorderPropertyPhotos
{
    /**
     * @param  list<int>  $orderedIds
     */
    public function __invoke(User $actor, Property $property, array $orderedIds): void
    {
        DB::transaction(function () use ($actor, $property, $orderedIds): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $current = $locked->getMedia(Property::PHOTOS)->pluck('id')->all();

            if (count($orderedIds) !== count($current) || array_diff($orderedIds, $current) !== []) {
                throw ActionRefused::because(
                    __('The photo order must include every photo belonging to this property.'),
                    'invalid_photo_order',
                );
            }

            Media::setNewOrder($orderedIds);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('property.updated')
                ->withProperties(['changed' => ['photo_order']])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property photos reordered');
        });
    }
}
