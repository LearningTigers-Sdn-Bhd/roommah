<?php

declare(strict_types=1);

namespace App\Actions\Packages;

use App\Enums\Rates\PackageUnit;
use App\Models\Facilities\FacilitySession;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanActivity;
use App\Models\Rates\RatePlanInclusion;
use App\Models\User;
use App\Services\Packages\PackageItinerary;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SavePackageSetup
{
    public function __construct(private PackageItinerary $itinerary) {}

    /** @param array<string,mixed> $data */
    public function __invoke(RatePlan $plan, array $data, User $actor): void
    {
        DB::transaction(function () use ($plan, $data, $actor): void {
            $plan = RatePlan::query()->where('property_id', $plan->property_id)->active()->lockForUpdate()->findOrFail($plan->id);
            if ($plan->fixed_nights === null && array_diff(array_keys($data), ['inclusions', 'activities'])) {
                throw ValidationException::withMessages(['prices' => __('Select a package plan to set package prices.')]);
            }
            if (isset($data['tour_facility_id']) && $plan->fixed_nights !== 0) {
                throw ValidationException::withMessages(['tour_facility_id' => __('Choose a day package for a tour facility.')]);
            }
            if (isset($data['legs'])) {
                $this->itinerary->validate($actor, $plan, $data['legs']);
                DB::table('rate_plan_package_legs')->where('property_id', $plan->property_id)->where('rate_plan_id', $plan->id)->delete();
                foreach ($data['legs'] as $order => $leg) {
                    DB::table('rate_plan_package_legs')->insert([...$leg, 'property_id' => $plan->property_id, 'rate_plan_id' => $plan->id, 'leg_order' => $order]);
                }
                unset($data['legs']);
            }
            $plan->fill(Arr::except($data, ['prices', 'inclusions', 'activities']))->save();
            if (isset($data['prices'])) {
                $this->prices($plan, $data['prices']);
            }
            foreach (['activities' => RatePlanActivity::class, 'inclusions' => RatePlanInclusion::class] as $key => $class) {
                if (! isset($data[$key])) {
                    continue;
                }
                $class::query()->where('property_id', $plan->property_id)->where('rate_plan_id', $plan->id)->delete();
                foreach (array_values($data[$key]) as $position => $row) {
                    if (isset($row['facility_session_id'])) {
                        FacilitySession::query()->where('property_id', $plan->property_id)->where('facility_id', $row['facility_id'])->findOrFail($row['facility_session_id']);
                    }
                    $item = new $class($row);
                    $item->property_id = $plan->property_id;
                    $item->rate_plan_id = $plan->id;
                    $item->position = $position;
                    $item->save();
                }
            }
        });
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function prices(RatePlan $plan, array $rows): void
    {
        $rooms = $plan->roomTypes()->where('room_types.property_id', $plan->property_id)->pluck('room_types.id')->all();
        $seen = [];
        foreach ($rows as $row) {
            $room = (int) ($row['room_type_id'] ?? 0);
            $min = (int) ($row['min_pax'] ?? 0);
            $max = (int) ($row['max_pax'] ?? PHP_INT_MAX);
            $groups = array_column($row['children'] ?? [], 'property_age_group_id');
            if ($plan->parent_rate_plan_id !== null || ($plan->fixed_nights === 0 ? $room !== 0 : ! in_array($room, $rooms, true))
                || $min > $max || count(array_unique($groups)) !== count($groups)
                || ($plan->package_unit === PackageUnit::PerRoom && ($groups || isset($row['min_guests'])))) {
                throw ValidationException::withMessages(['prices' => __('Check the linked rooms, guest limits and child prices on the original package.')]);
            }
            foreach ($seen[$room] ?? [] as [$start,$end,$low,$high]) {
                if ($row['arrival_from'] <= $end && $row['arrival_to'] >= $start && $min <= $high && $max >= $low) {
                    throw ValidationException::withMessages(['prices' => __('Periods overlap. Change the dates or guest tiers.')]);
                }
            }
            $seen[$room][] = [$row['arrival_from'], $row['arrival_to'], $min, $max];
        }
        $plan->packagePrices()->where('property_id', $plan->property_id)->delete();
        foreach ($rows as $row) {
            $price = $plan->packagePrices()->make(Arr::except($row, ['children']));
            $price->property_id = $plan->property_id;
            $price->save();
            $price->childAmounts()->createMany($row['children'] ?? []);
        }
    }
}
