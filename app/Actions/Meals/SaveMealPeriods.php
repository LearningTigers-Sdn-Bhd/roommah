<?php

declare(strict_types=1);

namespace App\Actions\Meals;

use App\Exceptions\ActionRefused;
use App\Models\Meals\MealPeriod;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Meals\MealPeriodOverlap;
use Illuminate\Support\Facades\DB;

final class SaveMealPeriods
{
    public function __construct(private readonly MealPeriodOverlap $overlap) {}

    /**
     * Save the property's meal periods from one list. A row with an id keeps that id, so rate plan inclusions and the
     * kitchen counts keep their reference. A row without one is new. Periods are never deleted, so the list must hold
     * every saved period.
     *
     * Returns false when nothing changed. Refuses, without writing, when the list does not match the saved periods or
     * two active periods overlap.
     *
     * @param  list<array{id: int|null, name: string, meal_type: string, starts_at: string, ends_at: string, active: bool}>  $periods  Times are `HH:MM`.
     */
    public function __invoke(Property $property, User $actor, array $periods): bool
    {
        return DB::transaction(function () use ($property, $actor, $periods): bool {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $existing = MealPeriod::query()->whereBelongsTo($locked)->get()->keyBy('id');
            $keptIds = array_values(array_filter(array_column($periods, 'id')));

            if (array_diff($keptIds, $existing->keys()->all()) !== [] || array_diff($existing->keys()->all(), $keptIds) !== []) {
                throw ActionRefused::because(__('The meal periods changed. Reload the page and try again.'), 'meal_periods_changed', 409);
            }

            if ($this->overlap->overlappingPositions($periods) !== []) {
                throw ActionRefused::because(__('These times overlap another active meal period.'), 'meal_periods_overlap');
            }

            $before = $existing->sortBy([['starts_at', 'asc'], ['id', 'asc']])->map($this->snapshot(...))->values()->all();
            $after = array_map(fn (array $row): array => $this->attributes($row), $periods);
            usort($after, fn (array $a, array $b): int => $a['starts_at'] <=> $b['starts_at']);

            if ($before === $after) {
                return false;
            }

            // Free every name that changes first, so names can move between rows in one save.
            foreach ($periods as $row) {
                if ($row['id'] !== null && $existing[$row['id']]->name !== $row['name']) {
                    MealPeriod::query()->whereKey($row['id'])->update(['name' => 'moving-'.$row['id']]);
                }
            }

            foreach ($periods as $row) {
                if ($row['id'] === null) {
                    $period = new MealPeriod($this->attributes($row));
                    $period->property_id = $locked->id;
                    $period->save();
                } else {
                    $existing[$row['id']]->fill($this->attributes($row))->save();
                }
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('meal_periods.updated')
                ->withProperties(['before' => $before, 'after' => $after])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Meal periods updated');

            return true;
        });
    }

    /**
     * @param  array{name: string, meal_type: string, starts_at: string, ends_at: string, active: bool}  $row
     * @return array{name: string, meal_type: string, starts_at: string, ends_at: string, active: bool}
     */
    private function attributes(array $row): array
    {
        return [
            'name' => $row['name'],
            'meal_type' => $row['meal_type'],
            'starts_at' => $row['starts_at'],
            'ends_at' => $row['ends_at'],
            'active' => $row['active'],
        ];
    }

    /**
     * @return array{name: string, meal_type: string, starts_at: string, ends_at: string, active: bool}
     */
    private function snapshot(MealPeriod $period): array
    {
        return [
            'name' => $period->name,
            'meal_type' => $period->meal_type->value,
            'starts_at' => substr($period->starts_at, 0, 5),
            'ends_at' => substr($period->ends_at, 0, 5),
            'active' => $period->active,
        ];
    }
}
