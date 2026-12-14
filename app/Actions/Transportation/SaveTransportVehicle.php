<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Transportation\TransportVehicle;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveTransportVehicle
{
    /**
     * Adds a vehicle or edits one. The mode is set once: an edit keeps it, whatever is sent.
     *
     * @param  array{name: string, registration: string|null, seats: int|null, active: bool}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes, ?TransportMode $mode = null, ?TransportVehicle $vehicle = null): TransportVehicle
    {
        return DB::transaction(function () use ($property, $actor, $attributes, $mode, $vehicle): TransportVehicle {
            $isNew = $vehicle === null;
            $vehicle = $isNew
                ? new TransportVehicle
                : TransportVehicle::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($vehicle->id);

            if ($isNew) {
                $vehicle->property_id = $property->id;
                $vehicle->mode = $mode ?? TransportMode::Road;
            }

            $vehicle->fill($attributes)->save();

            activity()
                ->performedOn($vehicle)
                ->causedBy($actor)
                ->event($isNew ? 'transport_vehicle.created' : 'transport_vehicle.updated')
                ->withProperties(['property_id' => $property->id, 'mode' => $vehicle->mode->value, 'name' => $vehicle->name])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log($isNew ? 'Transport vehicle added' : 'Transport vehicle updated');

            return $vehicle;
        });
    }
}
