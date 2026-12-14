<?php

declare(strict_types=1);

namespace App\Providers;

use App\Features\Transportation;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\TransportVehicle;
use App\Models\Transportation\UnitTransportLeg;
use App\Services\Transportation\TransportStayExtraSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class TransportationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TransportStayExtraSync::class], 'stay-extras');
    }

    public function boot(): void
    {
        Relation::morphMap([
            'transport_vehicle' => TransportVehicle::class,
            'transport_crew_member' => TransportCrewMember::class,
            'transport_route' => TransportRoute::class,
            'unit_transport_leg' => UnitTransportLeg::class,
            'transport_departure' => TransportDeparture::class,
            'transport_run' => TransportRun::class,
        ]);

        $bindings = [
            'transportRoute' => TransportRoute::class,
            'transportDeparture' => TransportDeparture::class,
            'transportVehicle' => TransportVehicle::class,
            'transportCrewMember' => TransportCrewMember::class,
        ];
        foreach ($bindings as $parameter => $model) {
            Route::pattern($parameter, '[0-9]{1,18}');
            Route::bind($parameter, static function (string $value, RoutingRoute $route) use ($model): Model {
                $property = $route->parameter('property');
                $property = $property instanceof Property ? $property : (new Property)->resolveRouteBinding($property);
                abort_unless($property instanceof Property, 404);

                $record = $model::query()->where('property_id', $property->id)->findOrFail((int) $value);
                if ($record instanceof TransportDeparture && $route->hasParameter('transportRoute')) {
                    /** @var TransportRoute $parent */
                    $parent = $route->parameter('transportRoute');
                    abort_unless($parent->id === $record->transport_route_id, 404);
                }
                if ($record instanceof TransportRoute || $record instanceof TransportVehicle) {
                    abort_unless(Transportation::allows($property, $record->mode), 404);
                }

                return $record;
            });
        }
    }
}
