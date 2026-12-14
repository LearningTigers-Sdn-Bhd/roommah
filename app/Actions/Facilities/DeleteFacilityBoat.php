<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Models\Facilities\FacilityBoat;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteFacilityBoat
{
    /** Soft archive so historical assignments can still resolve this boat. */
    public function __invoke(User $actor, FacilityBoat $boat): void
    {
        DB::transaction(function () use ($actor, $boat): void {
            $boat = FacilityBoat::query()->where('property_id', $boat->property_id)->lockForUpdate()->findOrFail($boat->id);

            // ponytail: No slot assignments in setup. Check pending slot usage under this lock once assignments exist.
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
