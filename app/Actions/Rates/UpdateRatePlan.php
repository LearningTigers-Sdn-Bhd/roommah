<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Rates\Weekday;
use App\Events\Rates\RatePlanStructureChanged;
use App\Events\Rates\RatesChanged;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateRatePlan
{
    /**
     * Save the details, cancellation terms, and optional arrival weekdays of an active rate plan.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $attributes): bool
    {
        try {
            return DB::transaction(function () use ($actor, $ratePlan, $attributes): bool {
                Property::query()->lockForUpdate()->findOrFail($ratePlan->property_id);
                $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

                if ($locked->archived_at !== null) {
                    throw ActionRefused::because(
                        __(':name is archived. Restore it before editing.', ['name' => $locked->name]),
                        'rate_plan_archived',
                    );
                }

                $hasWeekdays = array_key_exists('arrival_weekdays', $attributes);
                /** @var list<string> $weekdays */
                $weekdays = $hasWeekdays && is_array($attributes['arrival_weekdays'])
                    ? array_values(array_unique(array_map(strval(...), $attributes['arrival_weekdays'])))
                    : [];
                unset($attributes['arrival_weekdays']);

                foreach (['day_use_from', 'day_use_until'] as $time) {
                    if (is_string($attributes[$time] ?? null) && strlen($attributes[$time]) === 5) {
                        $attributes[$time] .= ':00';
                    }
                }

                $locked->fill($attributes);
                $changes = $locked->getDirty();

                if ($changes !== []) {
                    $locked->save();
                }

                $weekdaysChanged = $hasWeekdays && $this->syncArrivalWeekdays($locked, $weekdays);

                if ($changes === [] && ! $weekdaysChanged) {
                    return false;
                }

                $changedKeys = array_keys($changes);

                if ($weekdaysChanged) {
                    $changedKeys[] = 'arrival_weekdays';
                }

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('rate_plan.updated')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'changed' => $changedKeys,
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Rate plan updated');

                RatesChanged::dispatch(
                    $locked->property_id,
                    now()->toDateString(),
                    now()->addDays(RatesChanged::PLAN_WINDOW_DAYS)->toDateString(),
                    null,
                    $locked->id,
                );

                if (array_intersect($changedKeys, ['name', 'pricing_basis', 'extra_adult_amount', 'extra_child_amount', 'parent_rate_plan_id', 'day_use_min_hours', 'day_use_max_hours', 'day_use_from', 'day_use_until']) !== []) {
                    RatePlanStructureChanged::dispatch($locked->property_id);
                }

                return true;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'name' => __('Another active rate plan already uses this name.'),
            ]);
        }
    }

    /**
     * @param  list<string>  $wanted
     */
    private function syncArrivalWeekdays(RatePlan $ratePlan, array $wanted): bool
    {
        $current = $ratePlan->arrivalWeekdays()->get()
            ->map(static fn ($row): string => $row->weekday->value)
            ->all();

        sort($current);
        $sortedWanted = $wanted;
        sort($sortedWanted);

        if ($current === $sortedWanted) {
            return false;
        }

        $ratePlan->arrivalWeekdays()->whereNotIn('weekday', $sortedWanted)->delete();

        foreach (array_diff($sortedWanted, $current) as $weekday) {
            $ratePlan->arrivalWeekdays()->create(['weekday' => Weekday::from($weekday)]);
        }

        return true;
    }
}
