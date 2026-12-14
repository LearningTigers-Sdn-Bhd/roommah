<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Models\Facilities\FacilityGuide;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteFacilityGuide
{
    /** Soft archive so historical assignments can still resolve this guide. */
    public function __invoke(User $actor, FacilityGuide $guide): void
    {
        DB::transaction(function () use ($actor, $guide): void {
            $guide = FacilityGuide::query()->where('property_id', $guide->property_id)->lockForUpdate()->findOrFail($guide->id);

            // ponytail: No slot assignments in setup. Check pending slot usage under this lock once assignments exist.
            $guide->update(['active' => false]);
            $guide->delete();

            activity()->performedOn($guide)->causedBy($actor)->event('facility_guide.deleted')
                ->withProperties(['property_id' => $guide->property_id, 'name' => $guide->name])
                ->tap(static function (Activity $activity) use ($guide): void {
                    $activity->property_id = $guide->property_id;
                })->log('Guide deleted');
        });
    }
}
