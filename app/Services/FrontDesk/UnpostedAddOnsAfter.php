<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Catalogues\ChargingUnit;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

final class UnpostedAddOnsAfter
{
    /**
     * @return Builder<UnitAddOn>
     */
    public function query(ReservationUnit $unit, CarbonInterface $departure): Builder
    {
        $nightly = [ChargingUnit::PerNight->value, ChargingUnit::PerGuestNight->value];
        $date = $departure->toDateString();

        return UnitAddOn::query()
            ->where('reservation_unit_id', $unit->id)
            ->whereNull('folio_line_id')
            ->whereNotNull('service_date')
            ->where(static fn ($query) => $query
                ->where(static fn ($nightlyRows) => $nightlyRows
                    ->whereDate('service_date', '>=', $date)
                    ->whereHas('chargeItem', static fn ($item) => $item->whereIn('charging_unit', $nightly)))
                ->orWhereDate('service_date', '>', $date));
    }
}
