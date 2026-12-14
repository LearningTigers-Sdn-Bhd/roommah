<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Enums\Onboarding\StepState;
use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

final class BasicRateProgress
{
    private const int DAYS = 30;

    public function __invoke(Property $property): StepState
    {
        $roomTypes = $property->roomTypes()->active()->where('sell_unit', SellUnit::Room)->count();

        if ($roomTypes === 0) {
            return StepState::Done;
        }

        $from = now($property->settings?->time_zone);
        $plans = $property->ratePlans()->active()->nightly()->whereNull('parent_rate_plan_id')->where('is_complimentary', false);

        $coverage = Rate::query()->where('rates.property_id', $property->id)
            ->whereHas('roomType', static fn (Builder $types) => $types->active()
                ->where('property_id', $property->id)->where('sell_unit', SellUnit::Room))
            ->whereIn('rates.rate_plan_id', $plans->select('rate_plans.id'))
            ->join('rate_plan_room_types', static fn (JoinClause $join) => $join
                ->on('rate_plan_room_types.room_type_id', '=', 'rates.room_type_id')
                ->on('rate_plan_room_types.rate_plan_id', '=', 'rates.rate_plan_id'))
            ->whereNotNull('rates.amount')
            ->whereBetween('rates.date', [$from->toDateString(), $from->addDays(self::DAYS - 1)->toDateString()])
            ->selectRaw('rates.room_type_id, count(distinct rates.date) as priced_days')
            ->groupBy('rates.room_type_id', 'rates.rate_plan_id')
            ->toBase()->get();

        $covered = $coverage->filter(static fn (object $row): bool => (int) $row->priced_days === self::DAYS)
            ->unique('room_type_id')->count();

        return match (true) {
            $covered === $roomTypes => StepState::Done,
            $coverage->isNotEmpty() => StepState::InProgress,
            default => StepState::NotStarted,
        };
    }
}
