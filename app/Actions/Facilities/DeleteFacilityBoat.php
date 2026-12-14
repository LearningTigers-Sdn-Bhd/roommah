<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Exceptions\ActionRefused;
use App\Models\Facilities\FacilityBoat;
use App\Models\Facilities\FacilitySlotCrew;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Support\Facades\DB;

final class DeleteFacilityBoat
{
    public function __construct(private readonly PropertyBusinessDate $dates) {}

    /** Soft archive so historical assignments can still resolve this boat. */
    public function __invoke(User $actor, FacilityBoat $boat): void
    {
        DB::transaction(function () use ($actor, $boat): void {
            $boat = FacilityBoat::query()->where('property_id', $boat->property_id)->lockForUpdate()->findOrFail($boat->id);
            $today = $this->dates->date(Property::query()->findOrFail($boat->property_id))->toDateString();
            if (FacilitySlotCrew::query()->where('property_id', $boat->property_id)->where('slot_date', '>=', $today)->where('facility_boat_id', $boat->id)->exists()) {
                throw ActionRefused::because(__('This boat has upcoming activities. Assign another boat first.'), 'boat_has_upcoming_slots');
            }
            $boat->update(['active' => false]);
            $boat->delete();

            activity()->performedOn($boat)->causedBy($actor)->event('facility_boat.deleted')
                ->withProperties(['property_id' => $boat->property_id, 'name' => $boat->name])
                ->tap(static function (Activity $activity) use ($boat): void {
                    $activity->property_id = $boat->property_id;
                })->log('Boat deleted');
        });
    }
}
