<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;

final class RemovePropertyLogo
{
    public function __invoke(User $actor, Property $property): bool
    {
        if (! $property->hasMedia(Property::LOGO)) {
            return false;
        }

        $property->clearMediaCollection(Property::LOGO);

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('property.updated')
            ->withProperties(['changed' => ['logo']])
            ->tap(function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Property logo removed');

        return true;
    }
}
