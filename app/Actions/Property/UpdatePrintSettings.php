<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Saves the property's print settings and selected header tax registration numbers atomically.
 */
final class UpdatePrintSettings
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $taxIds
     */
    public function __invoke(User $actor, Property $property, array $attributes, ?array $taxIds = null): PrintSetting
    {
        return DB::transaction(function () use ($actor, $property, $attributes, $taxIds): PrintSetting {
            $setting = PrintSetting::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->first();

            if (! $setting instanceof PrintSetting) {
                $setting = new PrintSetting;
                $setting->property_id = $property->id;
            }

            $setting->fill($attributes);
            $dirtyKeys = array_keys($setting->getDirty());
            $setting->save();

            $taxesChanged = false;

            if ($taxIds !== null) {
                $uniqueIds = array_values(array_unique(array_map('intval', $taxIds)));
                $validCount = DB::table('taxes')
                    ->where('property_id', $property->id)
                    ->whereIn('id', $uniqueIds)
                    ->count();

                if ($validCount !== count($uniqueIds)) {
                    throw new InvalidArgumentException('One or more selected taxes do not belong to this property.');
                }

                $sync = $setting->taxes()->sync($uniqueIds);
                $taxesChanged = $sync['attached'] !== [] || $sync['detached'] !== [];
            }

            if ($dirtyKeys !== [] || $taxesChanged) {
                activity()
                    ->performedOn($setting)
                    ->causedBy($actor)
                    ->event('print_settings.updated')
                    ->withProperties([
                        'property_id' => $property->id,
                        'changed' => $taxesChanged ? [...$dirtyKeys, 'tax_ids'] : $dirtyKeys,
                    ])
                    ->log('Print settings updated');
            }

            return $setting->load('taxes');
        });
    }
}
