<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;
use Illuminate\Support\Facades\DB;

final class CancelStayTransport
{
    public function __construct(private readonly PlaceTransferOnRun $placeTransfer) {}

    public function __invoke(ReservationUnit $unit): void
    {
        $modes = Transportation::modes($unit->property);
        if ($modes === []) {
            return;
        }

        $legs = UnitTransportLeg::query()->where('property_id', $unit->property_id)
            ->where('reservation_unit_id', $unit->id)->whereIn('mode', $modes)->get();
        if ($legs->isEmpty()) {
            return;
        }

        // Keep posted rows for the immutable folio. A cancelled unit never consumes a seat.
        $addOns = $unit->addOns()->whereIn('id', DB::table('unit_transport_leg_add_ons')
            ->select('unit_add_on_id')->whereIn('unit_transport_leg_id', $legs->modelKeys()))
            ->whereNull('folio_line_id')->lockForUpdate()->get();
        foreach ($addOns as $addOn) {
            if (FolioLine::query()->where('property_id', $unit->property_id)->where('idempotency_key', 'addon:'.$addOn->id)->doesntExist()) {
                $addOn->delete();
            }
        }

        foreach ($legs as $leg) {
            if ($leg->mode === TransportMode::Road && $leg->transport_run_id !== null) {
                ($this->placeTransfer)($unit, $leg, null, null);
            }
        }
    }
}
