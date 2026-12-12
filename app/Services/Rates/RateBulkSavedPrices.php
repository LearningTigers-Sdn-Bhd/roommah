<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Models\Property\Property;
use App\Models\Rates\Rate;
use Illuminate\Support\Facades\Date;

/**
 * Saved weekday placeholder prices for the bulk rate editor.
 */
final class RateBulkSavedPrices
{
    public const int DEFAULT_DAYS = 28;

    /**
     * @return array<string, array<int, string|null>> Keyed `{plan_id}|{room_type_id}`, then ISO weekday 1..7.
     */
    public function forRange(Property $property, ?string $from, ?string $to, string $today): array
    {
        $first = Date::parse($from ?? $today)->startOfDay();
        $last = $from !== null && $to !== null ? Date::parse($to)->startOfDay() : $first->addDays(self::DEFAULT_DAYS - 1);
        $planIds = $property->ratePlans()->active()->pluck('id')->all();

        if ($planIds === []) {
            return [];
        }

        $prices = [];

        Rate::query()
            ->where('property_id', $property->id)
            ->whereIn('rate_plan_id', $planIds)
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->whereNotNull('amount')
            ->orderBy('date')
            ->toBase()
            ->get(['rate_plan_id', 'room_type_id', 'date', 'amount'])
            ->each(static function (object $row) use (&$prices): void {
                $key = $row->rate_plan_id.'|'.$row->room_type_id;
                $weekday = Date::parse((string) $row->date)->dayOfWeekIso;

                $prices[$key] ??= array_fill(1, 7, null);
                $prices[$key][$weekday] ??= (string) $row->amount;
            });

        return $prices;
    }
}
