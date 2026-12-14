<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Data\Rates\RateRestrictionsData;
use App\Events\Rates\RatesChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveBulkRates
{
    public function __construct(
        private SaveRates $saveRates,
    ) {}

    /**
     * Save prices and restrictions across multiple plans for a date range atomically.
     * Any invalid plan, room type, derived price write, or stay limit conflict rolls back the entire batch.
     *
     * @param  list<array{rate_plan_id: int, room_types: list<array{room_type_id: int, days: array<int, array{amount: string|null, hours: list<array{hours: int, amount: string}>, occupancy: list<array{adults: int, amount: string}>}>}>}>  $plans
     */
    public function __invoke(
        User $actor,
        Property $property,
        string $from,
        string $to,
        array $plans,
        RateRestrictionsData $restrictions,
    ): int {
        return DB::transaction(function () use ($actor, $property, $from, $to, $plans, $restrictions): int {
            $ratePlans = RatePlan::query()
                ->where('property_id', $property->id)
                ->whereIn('id', array_column($plans, 'rate_plan_id'))
                ->get()
                ->keyBy('id');

            $written = 0;
            $events = [];
            $collect = static function (RatesChanged $event) use (&$events): void {
                $events[] = $event;
            };

            foreach ($plans as $planInput) {
                $ratePlan = $ratePlans->get($planInput['rate_plan_id']);

                if ($ratePlan === null) {
                    throw ActionRefused::because(
                        __('The rate plan or room types changed. Reload the page and try again.'),
                        'rate_plan_not_found',
                    );
                }

                $written += ($this->saveRates)(
                    $actor,
                    $ratePlan,
                    $from,
                    $to,
                    $planInput['room_types'],
                    $restrictions,
                    $collect,
                );
            }

            foreach ($events as $event) {
                event($event);
            }

            return $written;
        });
    }
}
