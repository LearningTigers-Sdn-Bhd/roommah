<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Finds the last priced date per linked room type so staff see when rates are running out.
 */
final class RatesEndingCheck
{
    public const int WARNING_DAYS = 60;

    /**
     * @return array<int, string|null> Keyed by room_type_id.
     */
    public function pricedUntil(RatePlan $ratePlan): array
    {
        $roomTypeIds = $ratePlan->roomTypes()->whereNull('room_types.archived_at')->pluck('room_types.id');

        $lastDates = Rate::query()
            ->where('property_id', $ratePlan->property_id)
            ->where('rate_plan_id', $ratePlan->id)
            ->whereIn('room_type_id', $roomTypeIds)
            ->priced()
            ->groupBy('room_type_id')
            ->selectRaw('room_type_id, max(date) as last_date')
            ->pluck('last_date', 'room_type_id');

        $result = [];

        foreach ($roomTypeIds as $id) {
            $value = $lastDates->get($id);
            $result[(int) $id] = is_string($value) ? substr($value, 0, 10) : null;
        }

        return $result;
    }

    /**
     * @param  list<int>  $ratePlanIds
     * @return array<int, array<int, string>> Keyed by rate_plan_id then room_type_id.
     */
    public function pricedUntilByPlan(int $propertyId, array $ratePlanIds): array
    {
        if ($ratePlanIds === []) {
            return [];
        }

        $lastDates = [];

        Rate::query()
            ->where('property_id', $propertyId)
            ->whereIn('rate_plan_id', $ratePlanIds)
            ->priced()
            ->groupBy('rate_plan_id', 'room_type_id')
            ->selectRaw('rate_plan_id, room_type_id, max(date) as last_date')
            ->toBase()
            ->get()
            ->each(static function (object $row) use (&$lastDates): void {
                $planId = (int) $row->rate_plan_id;
                $roomTypeId = (int) $row->room_type_id;
                $lastDates[$planId][$roomTypeId] = substr((string) $row->last_date, 0, 10);
            });

        return $lastDates;
    }

    public function isEnding(?string $pricedUntil, CarbonInterface $today): bool
    {
        return $pricedUntil === null
            || Date::parse($pricedUntil)->lt($today->startOfDay()->addDays(self::WARNING_DAYS));
    }
}
