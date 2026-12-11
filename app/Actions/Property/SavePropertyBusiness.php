<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Property\PropertyLicence;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SavePropertyBusiness
{
    /**
     * @param  array{legal_name: string|null, registration_number: string|null, tin: string|null}  $attributes
     * @param  list<array{id?: int|null, issuer: string, number: string, expires_on: string|null, show_on_documents: bool}>  $licences
     */
    public function __invoke(User $actor, Property $property, array $attributes, array $licences): Property
    {
        return DB::transaction(function () use ($actor, $property, $attributes, $licences): Property {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $existing = $locked->licences()->get()->keyBy('id');
            $keptIds = array_values(array_filter(array_column($licences, 'id')));

            if (array_diff($keptIds, $existing->keys()->all()) !== []) {
                throw ActionRefused::because(
                    __('One or more licences do not belong to this property.'),
                    'invalid_licence_id',
                );
            }

            $changed = array_keys($locked->fill($attributes)->getDirty());

            $before = $existing->sortBy('position')->map($this->snapshot(...))->values()->all();
            $after = array_map(static fn (array $row): array => [
                'issuer' => trim($row['issuer']),
                'number' => trim($row['number']),
                'expires_on' => $row['expires_on'],
                'show_on_documents' => $row['show_on_documents'],
            ], $licences);

            if ($before !== $after || count($keptIds) !== count($licences)) {
                $changed[] = 'licences';
            }

            if ($changed === []) {
                return $locked;
            }

            $locked->save();
            $locked->licences()->whereNotIn('id', $keptIds)->delete();

            foreach ($licences as $position => $row) {
                $values = [
                    'issuer' => trim($row['issuer']),
                    'number' => trim($row['number']),
                    'expires_on' => $row['expires_on'],
                    'show_on_documents' => $row['show_on_documents'],
                    'position' => $position,
                ];

                $id = $row['id'] ?? null;

                if ($id === null) {
                    $locked->licences()->create($values);
                } else {
                    $locked->licences()->whereKey($id)->update($values);
                }
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('property.updated')
                ->withProperties(['changed' => $changed])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property business details updated');

            return $locked->refresh();
        });
    }

    /**
     * @return array{issuer: string, number: string, expires_on: string|null, show_on_documents: bool}
     */
    private function snapshot(PropertyLicence $licence): array
    {
        return [
            'issuer' => $licence->issuer,
            'number' => $licence->number,
            'expires_on' => $licence->expires_on?->toDateString(),
            'show_on_documents' => $licence->show_on_documents,
        ];
    }
}
