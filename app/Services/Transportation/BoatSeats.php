<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class BoatSeats
{
    /** @return Builder<TransportRun> */
    public function sailings(TransportDeparture $departure, string $date): Builder
    {
        return TransportRun::query()->where('property_id', $departure->property_id)
            ->where('mode', TransportMode::Boat)->where('transport_departure_id', $departure->id)
            ->where('date', $date)->orderBy('id');
    }

    public function dateField(TransportDirection $direction): string
    {
        return $direction === TransportDirection::In ? 'arrival_date' : 'departure_date';
    }

    public function limit(?TransportDeparture $departure, ?TransportRun $sailing): ?int
    {
        $vehicle = $sailing === null ? ($departure->defaultVehicle ?? $departure?->route->defaultVehicle) : $sailing->vehicle;

        return $vehicle->seats ?? $departure->seats ?? $departure?->route->seats;
    }

    /** Call after locking the departure, which serializes competing bookings even without a stored run. */
    public function used(TransportDeparture $departure, string $date, ?int $runId, bool $main, ?int $exceptUnit = null, bool $extra = false): int
    {
        $query = DB::table('unit_transport_legs as legs')
            ->join('reservation_units as units', 'units.id', '=', 'legs.reservation_unit_id')
            ->where('legs.property_id', $departure->property_id)
            ->where('units.property_id', $departure->property_id)
            ->where('legs.mode', TransportMode::Boat->value)
            ->where('legs.direction', $departure->direction->value)
            ->when(! $extra, fn ($rows) => $rows->where('legs.transport_departure_id', $departure->id))
            ->where('units.'.$this->dateField($departure->direction), $date)
            ->whereIn('units.status', [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value]);

        if ($exceptUnit !== null) {
            $query->where('units.id', '!=', $exceptUnit);
        }

        if ($runId === null) {
            $query->whereNull('legs.transport_run_id');
        } elseif ($main) {
            $query->where(fn ($rows) => $rows->whereNull('legs.transport_run_id')->orWhere('legs.transport_run_id', $runId));
        } else {
            $query->where('legs.transport_run_id', $runId);
        }

        return (int) $query->sum(DB::raw('units.adults + units.children'));
    }

    /** @return Builder<ReservationUnit> */
    public function guestsFrom(TransportDeparture $departure, string $floor, string $timeField): Builder
    {
        $dateField = $this->dateField($departure->direction);

        return ReservationUnit::query()->where('property_id', $departure->property_id)
            ->where($dateField, '>=', $floor)
            ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])
            ->whereExists(function ($legs) use ($departure, $dateField, $timeField): void {
                $legs->selectRaw('1')->from('unit_transport_legs as legs')
                    ->whereColumn('legs.reservation_unit_id', 'reservation_units.id')
                    ->where('legs.property_id', $departure->property_id)->where('legs.transport_departure_id', $departure->id)
                    ->whereNotExists(function ($runs) use ($dateField, $timeField): void {
                        $runs->selectRaw('1')->from('transport_runs as runs')
                            ->whereColumn('runs.property_id', 'legs.property_id')
                            ->whereColumn('runs.transport_departure_id', 'legs.transport_departure_id')
                            ->whereColumn('runs.date', 'reservation_units.'.$dateField)
                            ->whereNotNull('runs.'.$timeField)
                            ->whereRaw('runs.id = COALESCE(legs.transport_run_id, (SELECT min(main.id) FROM transport_runs AS main WHERE main.property_id = runs.property_id AND main.transport_departure_id = runs.transport_departure_id AND main.date = runs.date))');
                    });
            });
    }

    /** @return Builder<ReservationUnit> */
    public function guests(TransportDeparture $departure, string $date, ?int $runId = null, bool $main = true): Builder
    {
        return ReservationUnit::query()->where('property_id', $departure->property_id)
            ->where($this->dateField($departure->direction), $date)
            ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn, UnitStatus::CheckedOut])
            ->whereIn('id', DB::table('unit_transport_legs')->select('reservation_unit_id')
                ->where('property_id', $departure->property_id)
                ->where('transport_departure_id', $departure->id)
                ->where('direction', $departure->direction->value)
                ->when($runId !== null, fn ($legs) => $legs->where(function ($rows) use ($runId, $main): void {
                    $rows->where('transport_run_id', $runId);
                    if ($main) {
                        $rows->orWhereNull('transport_run_id');
                    }
                })));
    }
}
