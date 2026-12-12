<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class ExtendRates
{
    public function __construct(
        private UpsertRates $upsertRates,
    ) {}

    /**
     * Copy the last 7 priced days of each linked active room type forward by 12 months.
     * Date-specific flags (stop_sell, closed_to_arrival, closed_to_departure) are not copied.
     */
    public function __invoke(User $actor, RatePlan $ratePlan, CarbonInterface $today): int
    {
        return DB::transaction(function () use ($actor, $ratePlan, $today): int {
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before extending rates.', ['name' => $locked->name]),
                    'rate_plan_archived',
                );
            }

            if ($locked->parent_rate_plan_id !== null) {
                throw ActionRefused::because(
                    __('Derived rate plans follow their parent prices and do not need extending.'),
                    'derived_plan_cannot_extend',
                );
            }

            $linkedIds = $locked->roomTypes()
                ->where('room_types.property_id', $locked->property_id)
                ->whereNull('room_types.archived_at')
                ->pluck('room_types.id')
                ->all();

            $lastDates = Rate::query()
                ->where('property_id', $locked->property_id)
                ->where('rate_plan_id', $locked->id)
                ->whereIn('room_type_id', $linkedIds)
                ->priced()
                ->groupBy('room_type_id')
                ->selectRaw('room_type_id, max(date) as last_date')
                ->pluck('last_date', 'room_type_id');

            $rows = [];
            $occupancy = [];
            $hours = [];

            foreach ($lastDates as $roomTypeId => $lastDate) {
                $roomTypeId = (int) $roomTypeId;
                $last = Date::parse((string) $lastDate)->startOfDay();
                $start = $last->addDay()->max($today->toImmutable()->startOfDay());
                $end = $start->addMonthsNoOverflow(12)->subDay();

                $sources = Rate::query()
                    ->with(['occupancyPrices', 'hourPrices'])
                    ->where('property_id', $locked->property_id)
                    ->where('rate_plan_id', $locked->id)
                    ->where('room_type_id', $roomTypeId)
                    ->whereBetween('date', [$last->subDays(6)->toDateString(), $last->toDateString()])
                    ->get()
                    ->keyBy(static fn (Rate $rate): int => $rate->date->dayOfWeekIso);

                $existing = Rate::query()
                    ->where('property_id', $locked->property_id)
                    ->where('rate_plan_id', $locked->id)
                    ->where('room_type_id', $roomTypeId)
                    ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                    ->get()
                    ->keyBy(static fn (Rate $rate): string => $rate->date->toDateString());

                for ($date = $start; $date->lte($end); $date = $date->addDay()) {
                    $source = $sources->get($date->dayOfWeekIso);

                    if ($source === null) {
                        continue;
                    }

                    $current = $existing->get($date->toDateString());
                    $key = $roomTypeId.'|'.$date->toDateString();

                    $rows[] = [
                        'room_type_id' => $roomTypeId,
                        'date' => $date->toDateString(),
                        'amount' => $source->amount,
                        'min_stay' => $source->min_stay,
                        'max_stay' => $source->max_stay,
                        'closed_to_arrival' => $current->closed_to_arrival ?? false,
                        'closed_to_departure' => $current->closed_to_departure ?? false,
                        'stop_sell' => $current->stop_sell ?? false,
                    ];

                    if ($source->amount !== null) {
                        $occupancy[$key] = array_values($source->occupancyPrices
                            ->map(static fn ($price): array => ['adults' => $price->adults, 'amount' => $price->amount])
                            ->all());
                    }

                    if ($source->hourPrices->isNotEmpty()) {
                        $hours[$key] = array_values($source->hourPrices
                            ->map(static fn ($price): array => ['hours' => $price->hours, 'amount' => $price->amount])
                            ->all());
                    }
                }
            }

            $written = ($this->upsertRates)(
                $locked->property_id,
                $locked->id,
                $rows,
                $occupancy,
                $hours,
                $locked->day_use_min_hours,
                $locked->day_use_max_hours,
            );

            if ($written > 0) {
                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('rates.extended')
                    ->withProperties(['property_id' => $locked->property_id, 'dates' => $written])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Rates extended');
            }

            return $written;
        });
    }
}
