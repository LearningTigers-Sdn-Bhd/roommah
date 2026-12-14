<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Data\Rates\RateRestrictionsData;
use App\Events\Rates\RatesChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class SaveRateCalendarChanges
{
    public function __construct(
        private SaveRates $saveRates,
    ) {}

    /**
     * Save staged single-cell calendar edits atomically: all succeed or all roll back (with no RatesChanged emitted).
     *
     * @param  list<array{rate_plan_id: int, room_type_id: int, date: string, amount: string|null, occupancy: list<array{adults: int, amount: string}>, restrictions: RateRestrictionsData}>  $changes
     */
    public function __invoke(User $actor, Property $property, array $changes): int
    {
        return DB::transaction(function () use ($actor, $property, $changes): int {
            $plans = RatePlan::query()
                ->where('property_id', $property->id)
                ->whereIn('id', array_unique(array_column($changes, 'rate_plan_id')))
                ->get()
                ->keyBy('id');

            $events = [];
            $collect = static function (RatesChanged $event) use (&$events): void {
                $events[] = $event;
            };

            foreach ($changes as $change) {
                $plan = $plans->get($change['rate_plan_id']);

                if ($plan === null) {
                    throw ActionRefused::because(
                        __('The rate plan or room types changed. Reload the page and try again.'),
                        'rate_plan_not_found',
                    );
                }

                $days = $change['amount'] === null ? [] : [
                    Date::parse($change['date'])->dayOfWeekIso => [
                        'amount' => $change['amount'],
                        'hours' => [],
                        'occupancy' => $change['occupancy'],
                    ],
                ];

                ($this->saveRates)(
                    $actor,
                    $plan,
                    $change['date'],
                    $change['date'],
                    [['room_type_id' => $change['room_type_id'], 'days' => $days]],
                    $change['restrictions'],
                    $collect,
                );
            }

            foreach ($events as $event) {
                event($event);
            }

            return count($changes);
        });
    }
}
