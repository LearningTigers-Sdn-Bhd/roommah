<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;
use Carbon\CarbonImmutable;

final class SyncBoatStayDates
{
    public function __construct(private readonly ReserveBoatSeats $reserveSeats) {}

    public function __invoke(ReservationUnit $unit, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): void
    {
        if (! Transportation::allows($unit->property, TransportMode::Boat)) {
            return;
        }

        $legs = UnitTransportLeg::query()->where('property_id', $unit->property_id)
            ->where('reservation_unit_id', $unit->id)->where('mode', TransportMode::Boat)
            ->orderBy('transport_departure_id')->get();

        foreach ($legs as $leg) {
            $in = $leg->direction === TransportDirection::In;
            if ($in ? $oldArrival->isSameDay($unit->arrival_date) : $oldDeparture->isSameDay($unit->departure_date)) {
                continue;
            }

            if ($leg->transport_departure_id !== null) {
                [, , $time] = ($this->reserveSeats)($unit, $leg->direction, $leg->transport_departure_id, null);
                $unit->forceFill([$in ? 'arrival_time' : 'departure_time' => $time])->save();
            }

            $leg->forceFill(['transport_run_id' => null, 'ticked_at' => null, 'ticked_by' => null]);
            if ($leg->isDirty()) {
                $leg->save();
            }
        }
    }
}
