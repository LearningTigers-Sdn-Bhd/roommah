<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Facilities\SyncStayFacilities;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBoat;
use App\Models\Facilities\FacilityBooking;
use App\Models\Facilities\FacilityGuide;
use App\Models\Facilities\FacilitySession;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class FacilitiesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([SyncStayFacilities::class], 'stay-extras');
    }

    public function boot(): void
    {
        Relation::morphMap([
            'facility' => Facility::class, 'facility_session' => FacilitySession::class,
            'facility_guide' => FacilityGuide::class, 'facility_boat' => FacilityBoat::class, 'facility_booking' => FacilityBooking::class, 'event' => Event::class,
        ]);
        foreach (['facility' => Facility::class, 'facilitySession' => FacilitySession::class, 'facilityGuide' => FacilityGuide::class, 'facilityBoat' => FacilityBoat::class, 'facilityBooking' => FacilityBooking::class, 'event' => Event::class] as $parameter => $model) {
            Route::pattern($parameter, '[0-9]{1,18}');
            Route::bind($parameter, static function (string $id, RoutingRoute $route) use ($model): Model {
                $property = $route->parameter('property');
                $property = $property instanceof Property ? $property : (new Property)->resolveRouteBinding($property);
                abort_unless($property instanceof Property, 404);
                $row = $model::query()->where('property_id', $property->id)->findOrFail((int) $id);

                if ($row instanceof Facility && $route->hasParameter('kind')) {
                    abort_unless($row->kind->value === $route->parameter('kind'), 404);
                }
                if ($row instanceof FacilitySession) {
                    $facility = $route->parameter('facility');
                    abort_unless($facility instanceof Facility && $row->facility_id === $facility->id, 404);
                }

                return $row;
            });
        }
    }
}
