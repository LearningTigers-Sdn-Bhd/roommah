<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Models\Platform\Activity;
use App\Models\Transportation\TransportRoute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetTransportRouteAvailable
{
    public function __invoke(User $actor, TransportRoute $route, bool $active): void
    {
        DB::transaction(function () use ($actor, $route, $active): void {
            $locked = TransportRoute::query()->where('property_id', $route->property_id)->lockForUpdate()->findOrFail($route->id);

            if ($locked->active === $active) {
                return;
            }

            $locked->forceFill(['active' => $active])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('transport_route.'.($active ? 'turned_on' : 'turned_off'))
                ->withProperties(['property_id' => $locked->property_id, 'name' => $locked->name])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log($active ? 'Transport route turned on' : 'Transport route turned off');
        });
    }
}
