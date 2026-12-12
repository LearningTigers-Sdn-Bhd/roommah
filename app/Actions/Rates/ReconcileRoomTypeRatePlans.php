<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Illuminate\Support\Facades\DB;

final class ReconcileRoomTypeRatePlans
{
    /**
     * Keep a room type's plan links valid after it is created, restored, or changes sell unit.
     *
     * Links to plans whose basis no longer fits are detached. When an active room type then has no
     * active nightly plan, it is linked to the first active nightly plan (by position) whose basis fits.
     */
    public function __invoke(RoomType $roomType): void
    {
        DB::transaction(function () use ($roomType): void {
            Property::query()->lockForUpdate()->findOrFail($roomType->property_id);
            $locked = RoomType::query()->lockForUpdate()->findOrFail($roomType->id);

            $unfitting = $locked->ratePlans()->get()
                ->reject(static fn (RatePlan $ratePlan): bool => $ratePlan->pricing_basis->fits($locked->sell_unit))
                ->pluck('id')
                ->all();

            if ($unfitting !== []) {
                $locked->ratePlans()->detach($unfitting);
            }

            if ($locked->archived_at !== null || $locked->ratePlans()->active()->nightly()->exists()) {
                return;
            }

            $firstFitting = RatePlan::query()
                ->where('property_id', $locked->property_id)
                ->active()
                ->nightly()
                ->whereNull('parent_rate_plan_id')
                ->ordered()
                ->get()
                ->first(static fn (RatePlan $ratePlan): bool => $ratePlan->pricing_basis->fits($locked->sell_unit));

            if ($firstFitting !== null) {
                $locked->ratePlans()->attach($firstFitting->id);
            }
        });
    }
}
