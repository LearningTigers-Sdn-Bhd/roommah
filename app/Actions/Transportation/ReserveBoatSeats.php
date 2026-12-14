<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRun;
use App\Services\Transportation\BoatSeats;

final class ReserveBoatSeats
{
    public function __construct(private readonly BoatSeats $seats) {}

    /**
     * Called inside a stay transaction. Null run means the departure's main sailing.
     *
     * @return array{TransportDeparture, ?int, string}
     */
    public function __invoke(ReservationUnit $unit, TransportDirection $direction, ?int $departureId, ?int $runId): array
    {
        if ($departureId === null) {
            throw ActionRefused::because(__('Pick an available departure for this direction.'), 'departure_not_found');
        }

        $departure = TransportDeparture::query()->where('property_id', $unit->property_id)
            ->where('direction', $direction)->where('active', true)
            ->whereHas('route', fn ($query) => $query->where('mode', TransportMode::Boat)->where('active', true))
            ->with(['route.defaultVehicle', 'defaultVehicle'])->lockForUpdate()->find($departureId);

        if ($departure === null) {
            throw ActionRefused::because(__('Pick an available departure for this direction.'), 'departure_not_found');
        }

        $date = $unit->{$this->seats->dateField($direction)}->toDateString();
        $main = $this->seats->sailings($departure, $date)->with('vehicle')->first();
        $sailing = $runId === null || $main?->id === $runId ? $main : TransportRun::query()
            ->where('property_id', $unit->property_id)->where('mode', TransportMode::Boat)->where('kind', RunKind::Guests)
            ->where('date', $date)->where('direction', $direction)->where(fn ($query) => $query
            ->where('transport_departure_id', $departure->id)->orWhereNull('transport_departure_id'))
            ->with('vehicle')->lockForUpdate()->find($runId);

        if ($runId !== null && $sailing === null) {
            throw ActionRefused::because(__('Pick a sailing on this departure and date.'), 'sailing_not_found');
        }

        if ($sailing?->cancelled_at !== null) {
            throw ActionRefused::because(__('This sailing is cancelled. Pick another sailing.'), 'departure_cancelled');
        }

        $extra = $sailing !== null && $sailing->transport_departure_id === null;
        $limit = $this->seats->limit($extra ? null : $departure, $sailing);
        $isMain = $sailing?->id === $main?->id;
        if ($limit !== null && $this->seats->used($departure, $date, $sailing?->id, $isMain, $unit->id, $extra) + $unit->adults + $unit->children > $limit) {
            throw ActionRefused::because(__('This sailing does not have enough seats. Pick another sailing.'), 'boat_seats_full');
        }

        $time = $direction === TransportDirection::In ? ($sailing->arrives_at ?? $departure->arrives_at) : ($sailing->leaves_at ?? $departure->leaves_at);

        return [$departure, $isMain ? null : $sailing?->id, $time];
    }
}
