<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class AuditUnits
{
    /** @return Builder<ReservationUnit> */
    public function missingAssignment(int $propertyId, CarbonImmutable $date): Builder
    {
        return $this->units($propertyId, UnitStatus::CheckedIn)
            ->whereHas('nights', static fn ($q) => $q->where('date', $date->toDateString())->whereNull('room_id')->whereNull('bed_id'));
    }

    /** @return Builder<ReservationUnit> */
    public function missedArrivals(int $propertyId, CarbonImmutable $date): Builder
    {
        return $this->units($propertyId, UnitStatus::Confirmed)
            ->where('arrival_date', '<=', $date->toDateString())
            ->where('late_arrival_expected', false);
    }

    /** @return Builder<ReservationUnit> */
    public function overdueDepartures(int $propertyId, CarbonImmutable $date): Builder
    {
        return $this->units($propertyId, UnitStatus::CheckedIn)->where('departure_date', '<=', $date->toDateString());
    }

    /** @return Builder<ReservationUnit> */
    public function chargeableNights(int $propertyId, CarbonImmutable $date): Builder
    {
        return $this->units($propertyId, UnitStatus::CheckedIn)
            ->where('stay_type', StayType::Overnight->value)
            ->whereHas('nights', static fn ($q) => $q->where('date', $date->toDateString()));
    }

    /** @return Builder<ReservationUnit> */
    private function units(int $propertyId, UnitStatus $status): Builder
    {
        return ReservationUnit::query()->where('property_id', $propertyId)->where('status', $status->value);
    }
}
