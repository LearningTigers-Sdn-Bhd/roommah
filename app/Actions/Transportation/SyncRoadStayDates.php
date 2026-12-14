<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;
use Carbon\CarbonImmutable;

final class SyncRoadStayDates
{
    public function __construct(private readonly PlaceTransferOnRun $place) {}

    public function __invoke(ReservationUnit $unit, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): void
    {
        if (! Transportation::allows($unit->property, TransportMode::Road)) {
            return;
        }
        $legs = UnitTransportLeg::query()->where('property_id', $unit->property_id)->where('mode', TransportMode::Road)
            ->where('reservation_unit_id', $unit->id)->whereNotNull('transport_run_id')->with('run.crew')->orderBy('id')->get();

        foreach ($legs as $leg) {
            $sameDate = $leg->direction === TransportDirection::In ? $oldArrival->isSameDay($unit->arrival_date) : $oldDeparture->isSameDay($unit->departure_date);
            if ($sameDate) {
                continue;
            }
            $this->move($unit, $leg);
        }
    }

    public function move(ReservationUnit $unit, UnitTransportLeg $leg): void
    {
        $run = $leg->run;
        if ($run === null) {
            return;
        }
        $leader = $run->crew()->wherePivot('in_charge', true)->first();
        $new = ($this->place)($unit, $leg, $run->vehicle_id, $leader?->id);
        if ($new !== null && $new->id !== $run->id && $new->crew()->wherePivot('in_charge', false)->doesntExist()) {
            $guide = $run->crew->first(fn ($member): bool => $member->id !== $leader?->id);
            if ($guide !== null) {
                $new->crew()->attach($guide->id, ['property_id' => $unit->property_id, 'in_charge' => false]);
            }
        }
    }
}
