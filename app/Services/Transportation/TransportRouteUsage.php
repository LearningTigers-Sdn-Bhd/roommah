<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Enums\Reservations\UnitStatus;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\UnitTransportLeg;

/**
 * Where a route is still in use by a booking that can change.
 */
final class TransportRouteUsage
{
    /**
     * Whether a Confirmed or In house booking has a leg on the route.
     */
    public function hasOpenLegs(TransportRoute $route): bool
    {
        return UnitTransportLeg::query()
            ->where('property_id', $route->property_id)
            ->where(fn ($legs) => $legs->where('transport_route_id', $route->id)
                ->orWhereHas('departure', fn ($departures) => $departures->where('property_id', $route->property_id)->where('transport_route_id', $route->id)))
            ->whereHas('unit', fn ($units) => $units->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn]))
            ->exists();
    }
}
