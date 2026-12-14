<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRoute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveTransportRoute
{
    /**
     * Adds a route or edits one. The mode is set once. Every route is two-way, so there is no direction.
     *
     * @param  array{name: string, place: string, minutes: int|null, seats: int|null, per_person_charge_item_id: int|null, private_charge_item_id: int|null, default_vehicle_id: int|null}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes, ?TransportMode $mode = null, ?TransportRoute $route = null): TransportRoute
    {
        return DB::transaction(function () use ($property, $actor, $attributes, $mode, $route): TransportRoute {
            $isNew = $route === null;
            $route = $isNew
                ? new TransportRoute(['active' => true])
                : TransportRoute::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($route->id);

            if ($isNew) {
                $route->property_id = $property->id;
                $route->mode = $mode ?? TransportMode::Road;
            }

            $route->fill($attributes)->save();

            activity()
                ->performedOn($route)
                ->causedBy($actor)
                ->event($isNew ? 'transport_route.created' : 'transport_route.updated')
                ->withProperties(['property_id' => $property->id, 'mode' => $route->mode->value, 'name' => $route->name])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log($isNew ? 'Transport route added' : 'Transport route updated');

            return $route;
        });
    }
}
