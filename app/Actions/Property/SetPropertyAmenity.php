<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Enums\Platform\AmenityType;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Amenity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetPropertyAmenity
{
    /**
     * Turn one amenity on or off for the property. The amenity must be a Property amenity,
     * a retired one can only be turned off. Asking for the state it already has writes
     * nothing and logs nothing.
     */
    public function __invoke(User $actor, Property $property, int $amenityId, bool $on): bool
    {
        return DB::transaction(function () use ($actor, $property, $amenityId, $on): bool {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $amenity = Amenity::query()->ofType(AmenityType::Property)->lockForUpdate()->find($amenityId);

            if (! $amenity instanceof Amenity) {
                throw ActionRefused::because(
                    __('That amenity is not offered for properties. Reload the page and choose another.'),
                    'amenity_not_available',
                );
            }

            if ($property->amenities()->whereKey($amenity->id)->exists() === $on) {
                return false;
            }

            if ($on && ! $amenity->active) {
                throw ActionRefused::because(
                    __(':name is no longer offered. Leave it off, or choose another amenity.', ['name' => $amenity->name]),
                    'amenity_retired',
                );
            }

            $on
                ? $property->amenities()->attach($amenity->id)
                : $property->amenities()->detach($amenity->id);

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('property.amenities_changed')
                ->withProperties([
                    'property_id' => $property->id,
                    'added' => $on ? [$amenity->id] : [],
                    'removed' => $on ? [] : [$amenity->id],
                ])
                ->tap(fn ($activity) => $activity->property_id = $property->id)
                ->log('Property amenities changed');

            return true;
        });
    }
}
