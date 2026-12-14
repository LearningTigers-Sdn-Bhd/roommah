<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Transportation\TransportRoute;
use App\Models\User;
use App\Services\Transportation\TransportRouteUsage;
use Illuminate\Support\Facades\DB;

final class DeleteTransportRoute
{
    public function __construct(private readonly TransportRouteUsage $usage) {}

    /**
     * Soft deletes the route and turns it off. Past legs keep reading it. Refused while an open booking has a leg on it.
     */
    public function __invoke(User $actor, TransportRoute $route): void
    {
        DB::transaction(function () use ($actor, $route): void {
            $locked = TransportRoute::query()->where('property_id', $route->property_id)->lockForUpdate()->findOrFail($route->id);

            if ($this->usage->hasOpenLegs($locked)) {
                throw ActionRefused::because(__('Move or remove those trips first, or turn the route off.'), 'route_in_use');
            }

            $locked->forceFill(['active' => false])->save();
            $locked->delete();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('transport_route.deleted')
                ->withProperties(['property_id' => $locked->property_id, 'name' => $locked->name])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Transport route deleted');
        });
    }
}
