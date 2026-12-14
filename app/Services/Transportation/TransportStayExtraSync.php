<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Actions\Transportation\SyncLegCharge;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use App\Services\Reservations\Contracts\StayExtraSync;

final class TransportStayExtraSync implements StayExtraSync
{
    public function __construct(private readonly SyncLegCharge $syncCharge) {}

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
            ->whereDoesntHave('addOns', static fn ($query) => $query->whereNotNull('unit_add_ons.folio_line_id'))
            ->with('route')
            ->orderBy('id')
            ->get();

        foreach ($legs as $leg) {
            ($this->syncCharge)($actor, $unit, $leg);
        }
    }
}
