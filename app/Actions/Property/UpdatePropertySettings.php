<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\User;
use App\Services\Property\SettingsLock;
use Illuminate\Support\Facades\DB;

final class UpdatePropertySettings
{
    public function __construct(
        private SettingsLock $settingsLock,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(User $actor, Property $property, array $attributes): PropertySetting
    {
        return DB::transaction(function () use ($actor, $property, $attributes): PropertySetting {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $settings = $locked->settings()->lockForUpdate()->firstOrFail();

            if (array_key_exists('currency', $attributes) && is_string($attributes['currency'])) {
                $attributes['currency'] = strtoupper($attributes['currency']);
            }

            if ($this->settingsLock->locksCoreSettings($locked)) {
                if (array_key_exists('currency', $attributes) && $attributes['currency'] !== $settings->currency) {
                    throw ActionRefused::because(
                        __('Currency cannot be changed after a property is live.'),
                        'currency_locked_live',
                    );
                }

                if (array_key_exists('time_zone', $attributes) && $attributes['time_zone'] !== $settings->time_zone) {
                    throw ActionRefused::because(
                        __('Time zone cannot be changed after a property is live.'),
                        'time_zone_locked_live',
                    );
                }
            }

            $settings->fill($attributes);
            $changes = $settings->getDirty();

            if ($changes === []) {
                return $settings;
            }

            $settings->save();

            activity()
                ->performedOn($settings)
                ->causedBy($actor)
                ->event('property.settings.updated')
                ->withProperties(['changed' => array_keys($changes)])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property settings updated');

            return $settings->refresh();
        });
    }
}
