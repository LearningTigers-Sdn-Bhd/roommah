<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Data\Transportation\TransportLegRowData;
use App\Data\Transportation\TransportRouteData;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\UnitTransportLeg;
use Illuminate\Support\Collection;

/**
 * The rows of a reservation's Transport tab: every leg of every room, in travel order. A leg that is not set shows as
 * one "not set" row per mode and direction.
 */
final class ReservationTransport
{
    /**
     * @return list<TransportLegRowData>
     */
    public function rows(Reservation $reservation): array
    {
        $modes = Transportation::modes($reservation->property);
        $units = $reservation->units()->orderBy('id')->get();
        $legs = UnitTransportLeg::query()
            ->where('property_id', $reservation->property_id)
            ->whereIn('reservation_unit_id', $units->modelKeys())
            ->with(['route', 'departure.route'])
            ->orderBy('part')
            ->get()
            ->groupBy(fn (UnitTransportLeg $leg): string => $leg->reservation_unit_id.'|'.$leg->mode->value.'|'.$leg->direction->value);

        $rows = [];

        foreach ($units as $unit) {
            foreach ($this->travelOrder($modes) as [$mode, $direction]) {
                if ($mode === TransportMode::Boat && $unit->stay_type === StayType::DayUse) {
                    continue;
                }

                $canChange = $this->canChange($unit, $direction);
                /** @var Collection<int, UnitTransportLeg> $set */
                $set = $legs->get($unit->id.'|'.$mode->value.'|'.$direction->value, collect());

                if ($set->isEmpty() && $canChange) {
                    $rows[] = TransportLegRowData::notSet($unit->id, $mode, $direction, true);
                }

                foreach ($set as $leg) {
                    $time = $direction === TransportDirection::In ? $unit->arrival_time : $unit->departure_time;
                    $rows[] = TransportLegRowData::fromLeg($leg, $time, $canChange);
                }
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{arrival:string,departure:string}>  $units
     * @return list<array<string,mixed>>
     */
    public function sailings(Property $property, array $units): array
    {
        if (! Transportation::allows($property, TransportMode::Boat)) {
            return [];
        }

        $dates = array_unique([...array_column($units, 'arrival'), ...array_column($units, 'departure')]);

        return array_values(TransportRun::query()->where('property_id', $property->id)->where('mode', TransportMode::Boat)
            ->where('kind', RunKind::Guests)->whereIn('date', $dates)->whereNull('cancelled_at')
            ->with(['vehicle' => fn ($q) => $q->where('property_id', $property->id)])->orderBy('id')->get()
            ->map(static fn (TransportRun $run): array => [
                'id' => $run->id, 'date' => $run->date->toDateString(), 'direction' => $run->direction?->value,
                'departureId' => $run->transport_departure_id, 'boat' => $run->vehicle?->name,
                'time' => $run->leaves_at === null ? null : substr($run->leaves_at, 0, 5),
            ])->all());
    }

    /**
     * @return list<array{id: int, roomType: string, arrival: string, departure: string, status: string}>
     */
    public function units(Reservation $reservation): array
    {
        return array_values($reservation->units()
            ->where('property_id', $reservation->property_id)
            ->orderBy('id')
            ->with(['roomType' => fn ($query) => $query->where('property_id', $reservation->property_id)->select('id', 'name')])
            ->get(['id', 'room_type_id', 'arrival_date', 'departure_date', 'status'])
            ->map(static fn (ReservationUnit $unit): array => [
                'id' => $unit->id,
                'roomType' => $unit->roomType->name,
                'arrival' => $unit->arrival_date->toDateString(),
                'departure' => $unit->departure_date->toDateString(),
                'status' => $unit->status->value,
            ])
            ->all());
    }

    /**
     * @return list<TransportRouteData>
     */
    public function routes(Property $property): array
    {
        $modes = array_map(static fn (TransportMode $mode): string => $mode->value, Transportation::modes($property));

        if ($modes === []) {
            return [];
        }

        return array_values(TransportRoute::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->whereIn('mode', $modes)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(TransportRouteData::fromModel(...))
            ->all());
    }

    /**
     * @return list<array{id: int, routeId: int, direction: string, leavesAt: string, arrivesAt: string, pickupPoint: string|null}>
     */
    public function departures(Property $property): array
    {
        if (! Transportation::allows($property, TransportMode::Boat)) {
            return [];
        }

        return array_values(TransportDeparture::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->ordered()
            ->get(['id', 'transport_route_id', 'direction', 'leaves_at', 'arrives_at', 'pickup_point'])
            ->map(static fn (TransportDeparture $departure): array => [
                'id' => $departure->id,
                'routeId' => $departure->transport_route_id,
                'direction' => $departure->direction->value,
                'leavesAt' => substr($departure->leaves_at, 0, 5),
                'arrivesAt' => substr($departure->arrives_at, 0, 5),
                'pickupPoint' => $departure->pickup_point,
            ])
            ->all());
    }

    /**
     * In: road then boat. Out: boat then road.
     *
     * @param  list<TransportMode>  $modes
     * @return list<array{0: TransportMode, 1: TransportDirection}>
     */
    private function travelOrder(array $modes): array
    {
        $order = [];

        foreach ([TransportMode::Road, TransportMode::Boat] as $mode) {
            if (in_array($mode, $modes, true)) {
                $order[] = [$mode, TransportDirection::In];
            }
        }

        foreach ([TransportMode::Boat, TransportMode::Road] as $mode) {
            if (in_array($mode, $modes, true)) {
                $order[] = [$mode, TransportDirection::Out];
            }
        }

        return $order;
    }

    private function canChange(ReservationUnit $unit, TransportDirection $direction): bool
    {
        return $direction === TransportDirection::In
            ? $unit->status === UnitStatus::Confirmed
            : in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true);
    }
}
