<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Property\SettingsLock;

final class UpdatePropertyProfile
{
    public function __construct(
        private SettingsLock $settingsLock,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(User $actor, Property $property, array $attributes): Property
    {
        if (
            array_key_exists('country_code', $attributes)
            && $this->settingsLock->locksCoreSettings($property)
            && strtoupper((string) $attributes['country_code']) !== $property->country_code
        ) {
            throw ActionRefused::because(
                __('Country cannot be changed after a property is live.'),
                'country_locked_live',
            );
        }

        if (array_key_exists('country_code', $attributes) && is_string($attributes['country_code'])) {
            $attributes['country_code'] = strtoupper($attributes['country_code']);
        }

        $property->fill($attributes);
        $changes = $property->getDirty();

        if ($changes === []) {
            return $property;
        }

        $property->save();

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('property.updated')
            ->withProperties(['changed' => array_keys($changes)])
            ->tap(function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Property profile updated');

        return $property->refresh();
    }
}
