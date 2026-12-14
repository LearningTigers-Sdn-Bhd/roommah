<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Exceptions\ActionRefused;
use App\Models\Facilities\FacilityGuide;
use App\Models\Facilities\FacilitySlotCrew;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Support\Facades\DB;

final class DeleteFacilityGuide
{
    public function __construct(private readonly PropertyBusinessDate $dates) {}

    /** Soft archive so historical assignments can still resolve this guide. */
    public function __invoke(User $actor, FacilityGuide $guide): void
    {
        DB::transaction(function () use ($actor, $guide): void {
            $guide = FacilityGuide::query()->where('property_id', $guide->property_id)->lockForUpdate()->findOrFail($guide->id);
            $today = $this->dates->date(Property::query()->findOrFail($guide->property_id))->toDateString();
            $upcoming = FacilitySlotCrew::query()->where('property_id', $guide->property_id)->where('slot_date', '>=', $today)
                ->where(fn ($query) => $query->where('facility_guide_id', $guide->id)->orWhere('facility_boatman_id', $guide->id))->exists();
            if ($upcoming) {
                throw ActionRefused::because(__('This guide has upcoming activities. Assign someone else first.'), 'guide_has_upcoming_slots');
            }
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
