<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\UnitTransportLeg;

final class PlaceTransferOnRun
{
    public function __invoke(ReservationUnit $unit, UnitTransportLeg $leg, ?int $vehicle, ?int $driver): ?TransportRun
    {
        // Serialize find-or-create and empty-run cleanup, including driver-only runs.
        Property::query()->whereKey($unit->property_id)->lockForUpdate()->firstOrFail(['id']);
        $old = $leg->transport_run_id;
        $run = $vehicle === null && $driver === null ? null : $this->findOrCreate($unit, $leg, $vehicle, $driver);
        if ($old !== $run?->id) {
            $leg->transport_run_id = $run?->id;
            $leg->ticked_at = null;
            $leg->ticked_by = null;
        }
        $leg->save();
        if ($old !== null && $old !== $run?->id) {
            $this->deleteEmpty($unit->property_id, $old);
        }

        return $run;
    }

    public function removeEmpty(int $propertyId, int $runId): void
    {
        Property::query()->whereKey($propertyId)->lockForUpdate()->firstOrFail(['id']);
        $this->deleteEmpty($propertyId, $runId);
    }

    private function deleteEmpty(int $propertyId, int $runId): void
    {
        if (UnitTransportLeg::query()->where('property_id', $propertyId)->where('transport_run_id', $runId)->doesntExist()) {
            TransportRun::query()->where('property_id', $propertyId)->where('mode', TransportMode::Road)
                ->where('kind', RunKind::Guests)->whereKey($runId)->delete();
        }
    }

    private function findOrCreate(ReservationUnit $unit, UnitTransportLeg $leg, ?int $vehicle, ?int $driver): TransportRun
    {
        $date = $leg->direction === TransportDirection::In ? $unit->arrival_date : $unit->departure_date;
        $match = TransportRun::query()->where('property_id', $unit->property_id)
            ->where('mode', TransportMode::Road)->where('kind', RunKind::Guests)
            ->where('date', $date->toDateString())->where('direction', $leg->direction)
            ->where('leaves_at', $leg->pickup_time)->where('vehicle_id', $vehicle)
            ->when($driver === null,
                fn ($query) => $query->whereDoesntHave('crew', fn ($crew) => $crew->where('transport_run_crew.in_charge', true)),
                fn ($query) => $query->whereHas('crew', fn ($crew) => $crew->where('transport_run_crew.in_charge', true)->where('transport_crew.id', $driver)))
            ->orderBy('id')->first();

        if ($match !== null) {
            return $match;
        }

        $run = (new TransportRun)->forceFill(['property_id' => $unit->property_id, 'mode' => TransportMode::Road,
            'kind' => RunKind::Guests, 'date' => $date, 'direction' => $leg->direction,
            'leaves_at' => $leg->pickup_time, 'vehicle_id' => $vehicle]);
        $run->save();
        if ($driver !== null) {
            $run->crew()->attach($driver, ['property_id' => $unit->property_id, 'in_charge' => true]);
        }

        return $run;
    }
}
