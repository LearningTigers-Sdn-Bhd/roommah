<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Data\Transportation\TransportRouteData;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Transportation\TransportMode;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportVehicle;

final class BoatSchedule
{
    public function __construct(private readonly TransportFares $fares) {}

    /** @return array<string, mixed> */
    public function assignments(Property $property): array
    {
        return [
            'vehicles' => TransportVehicle::query()->where('property_id', $property->id)
                ->where('mode', TransportMode::Boat)->where('active', true)->orderBy('name')->get(['id', 'name', 'seats'])->toArray(),
            'crew' => TransportCrewMember::query()->where('property_id', $property->id)
                ->where('active', true)->orderBy('name')->get(['id', 'name'])->toArray(),
        ];
    }

    /** @return array<string, mixed> */
    public function forRoute(TransportRoute $route): array
    {
        $departures = TransportDeparture::query()->where('property_id', $route->property_id)->where('transport_route_id', $route->id)
            ->with('crew')->orderBy('leaves_at')->orderBy('id')->get();

        return [
            ...$this->assignments($route->property),
            'route' => TransportRouteData::fromModel($route),
            'fares' => array_map(static fn (ChargeItem $fare): array => ['id' => $fare->id, 'name' => $fare->name, 'price' => $fare->default_amount], $this->fares->options($route->property, ChargingUnit::PerGuest)),
            'departures' => $departures->map(static fn (TransportDeparture $row): array => [
                'id' => $row->id, 'direction' => $row->direction->value,
                'leavesAt' => substr($row->leaves_at, 0, 5), 'arrivesAt' => substr($row->arrives_at, 0, 5),
                'pickupPoint' => $row->pickup_point, 'seats' => $row->seats, 'chargeItemId' => $row->charge_item_id,
                'defaultVehicleId' => $row->default_vehicle_id, 'active' => $row->active, 'crew' => $row->crew->modelKeys(),
            ])->all(),
        ];
    }
}
