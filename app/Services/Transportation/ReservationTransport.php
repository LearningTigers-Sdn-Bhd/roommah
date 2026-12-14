<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Data\Transportation\TransportLegRowData;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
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
        if ($unit->stay_type === StayType::DayUse) {
            return false;
        }

        return $direction === TransportDirection::In
            ? $unit->status === UnitStatus::Confirmed
            : in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true);
    }
}
