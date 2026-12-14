<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Actions\Transportation\CancelStayTransport;
use App\Actions\Transportation\ReserveBoatSeats;
use App\Actions\Transportation\SyncBoatStayDates;
use App\Actions\Transportation\SyncLegCharge;
use App\Actions\Transportation\SyncRoadStayDates;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use App\Services\Reservations\Contracts\StayExtraSync;
use Carbon\CarbonImmutable;

final class TransportStayExtraSync implements StayExtraSync
{
    public function __construct(
        private readonly SyncLegCharge $syncCharge,
        private readonly ReserveBoatSeats $reserveSeats,
        private readonly SyncBoatStayDates $syncBoatDates,
        private readonly CancelStayTransport $cancelTransport,
        private readonly SyncRoadStayDates $syncRoadDates,
    ) {}

    /**
     * A per person fare follows the guests. A leg whose charge is already posted keeps it. A private fare is
     * charged once per trip, so it does not change.
     */
    public function partyChanged(User $actor, ReservationUnit $unit): void
    {
        $modes = Transportation::modes($unit->property);
        if ($modes === []) {
            return;
        }

        $legs = UnitTransportLeg::query()
            ->where('property_id', $unit->property_id)
            ->where('reservation_unit_id', $unit->id)
            ->whereIn('mode', array_map(static fn (TransportMode $mode): string => $mode->value, $modes))
            ->where('charge_type', TransportChargeType::PerPerson->value)
            ->with(['route', 'departure.route'])
            ->withExists(['addOns as has_posted_fare' => static fn ($query) => $query->whereNotNull('unit_add_ons.folio_line_id')])
            ->orderBy('transport_departure_id')->orderBy('id')
            ->get();

        foreach ($legs as $leg) {
            if ($leg->transport_departure_id !== null) {
                ($this->reserveSeats)($unit, $leg->direction, $leg->transport_departure_id, $leg->transport_run_id);
            }
            if (! $leg->getAttribute('has_posted_fare')) {
                ($this->syncCharge)($actor, $unit, $leg);
            }
        }
    }

    public function datesChanged(?User $actor, ReservationUnit $unit, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): void
    {
        ($this->syncBoatDates)($unit, $oldArrival, $oldDeparture);
        ($this->syncRoadDates)($unit, $oldArrival, $oldDeparture);
    }

    public function cancelled(?User $actor, ReservationUnit $unit): void
    {
        ($this->cancelTransport)($unit);
    }
}
