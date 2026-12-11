<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;

final class RemovePropertyPhoto
{
    public function __invoke(User $actor, Property $property, int $mediaId): void
    {
        $photo = $property->getMedia(Property::PHOTOS)->firstWhere('id', $mediaId);

        if ($photo === null) {
            throw ActionRefused::because(
                __('That photo does not belong to this property.'),
                'photo_not_found',
                404,
            );
        }

        $photo->delete();

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('property.updated')
            ->withProperties(['changed' => ['photos'], 'removed' => 1])
            ->tap(function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Property photo removed');
    }
}
