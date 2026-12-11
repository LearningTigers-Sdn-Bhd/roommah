<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Events\Property\AgeGroupsSaved;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveAgeGroups
{
    /**
     * Replace the property's age groups with an ordered list starting at age 0.
     *
     * @param  list<array{id?: int|null, label: string, max_age: int}>  $groups
     */
    public function __invoke(Property $property, User $actor, array $groups): void
    {
        DB::transaction(function () use ($property, $actor, $groups): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $existing = $locked->ageGroups()->get()->keyBy('id');
            $keptIds = array_values(array_filter(array_column($groups, 'id')));

            if (array_diff($keptIds, $existing->keys()->all()) !== []) {
                throw ActionRefused::because(
                    __('One or more age groups do not belong to this property.'),
                    'invalid_age_group_id',
                );
            }

            $wanted = [];
            $minAge = 0;

            foreach ($groups as $group) {
                $label = trim($group['label']);
                $maxAge = $group['max_age'];

                if ($maxAge < $minAge || $maxAge > 17) {
                    throw ActionRefused::because(
                        __('Each age group must end between its starting age and 17.'),
                        'invalid_age_group_range',
                    );
                }

                $wanted[] = [
                    'id' => $group['id'] ?? null,
                    'label' => $label,
                    'min_age' => $minAge,
                    'max_age' => $maxAge,
                ];
                $minAge = $maxAge + 1;
            }

            $before = $existing->sortBy('min_age')->map(static fn (PropertyAgeGroup $group): array => [
                'label' => $group->label,
                'min_age' => $group->min_age,
                'max_age' => $group->max_age,
            ])->values()->all();

            $after = array_map(static fn (array $row): array => [
                'label' => $row['label'],
                'min_age' => $row['min_age'],
                'max_age' => $row['max_age'],
            ], $wanted);

            if ($before === $after && count($keptIds) === count($wanted)) {
                return;
            }

            $locked->ageGroups()->whereNotIn('id', $keptIds)->delete();

            // Free changed labels first so two rows can swap names in one save.
            foreach ($wanted as $row) {
                if ($row['id'] !== null && $existing[$row['id']]->label !== $row['label']) {
                    $locked->ageGroups()->whereKey($row['id'])->update(['label' => 'moving-'.$row['id']]);
                }
            }

            foreach ($wanted as $row) {
                $attributes = [
                    'label' => $row['label'],
                    'min_age' => $row['min_age'],
                    'max_age' => $row['max_age'],
                ];

                if ($row['id'] === null) {
                    $locked->ageGroups()->create($attributes);
                } else {
                    $locked->ageGroups()->whereKey($row['id'])->update($attributes);
                }
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('age_groups.updated')
                ->withProperties(['before' => $before, 'after' => $after])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Age groups updated');

            AgeGroupsSaved::dispatch($locked);
        });
    }
}
