<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Models\Facilities\FacilityBoat;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveFacilityBoat
{
    /** @param array{name: string, seats: int|null, active?: bool} $attributes */
    public function __invoke(User $actor, Property $property, array $attributes, ?FacilityBoat $boat = null): FacilityBoat
    {
        return DB::transaction(function () use ($actor, $property, $attributes, $boat): FacilityBoat {
            $isNew = $boat === null;
            $boat = $isNew
                ? new FacilityBoat(['active' => true])
                : FacilityBoat::query()->whereBelongsTo($property)->lockForUpdate()->findOrFail($boat->id);

            if ($isNew) {
                $boat->property()->associate($property);
            }

            try {
                $boat->fill($attributes)->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['name' => __('Another boat already uses this name.')]);
            }

            activity()->performedOn($boat)->causedBy($actor)->event($isNew ? 'facility_boat.created' : 'facility_boat.updated')
                ->withProperties(['property_id' => $property->id, 'name' => $boat->name])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log($isNew ? 'Boat added' : 'Boat updated');

            return $boat;
        });
    }
}
