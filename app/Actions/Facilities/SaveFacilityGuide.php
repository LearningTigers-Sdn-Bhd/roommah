<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Models\Facilities\FacilityGuide;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveFacilityGuide
{
    /** @param array{name: string, phone: string|null, active?: bool} $attributes */
    public function __invoke(User $actor, Property $property, array $attributes, ?FacilityGuide $guide = null): FacilityGuide
    {
        return DB::transaction(function () use ($actor, $property, $attributes, $guide): FacilityGuide {
            $isNew = $guide === null;
            $guide = $isNew
                ? new FacilityGuide(['active' => true])
                : FacilityGuide::query()->whereBelongsTo($property)->lockForUpdate()->findOrFail($guide->id);

            if ($isNew) {
                $guide->property()->associate($property);
            }

            try {
                $guide->fill($attributes)->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['name' => __('Another guide already uses this name.')]);
            }

            activity()->performedOn($guide)->causedBy($actor)->event($isNew ? 'facility_guide.created' : 'facility_guide.updated')
                ->withProperties(['property_id' => $property->id, 'name' => $guide->name])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log($isNew ? 'Guide added' : 'Guide updated');

            return $guide;
        });
    }
}
