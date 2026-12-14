<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\Reservations\UnitStatus;
use App\Models\NightAudit\NightAuditException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class AuditExceptions
{
    /** @return Builder<NightAuditException> */
    public function open(int $propertyId): Builder
    {
        return NightAuditException::query()->where('night_audit_exceptions.property_id', $propertyId)->open();
    }

    /** @return Builder<NightAuditException> */
    public function stale(int $propertyId): Builder
    {
        return $this->open($propertyId)->where($this->staleSubject(...));
    }

    /** @return Builder<NightAuditException> */
    public function carried(int $propertyId, CarbonImmutable $date): Builder
    {
        return $this->open($propertyId)
            ->whereHas('unit.reservation')
            ->whereHas('audit.businessDate', static fn ($dates) => $dates->where('date', '<', $date->toDateString()))
            ->whereNot($this->staleSubject(...));
    }

    /** @param Builder<NightAuditException> $exceptions */
    private function staleSubject(Builder $exceptions): void
    {
        $exceptions
            ->where(static fn (Builder $arrivals) => $arrivals
                ->where('type', AuditExceptionType::MissedArrival->value)
                ->whereHas('unit', static fn ($units) => $units->where('status', '!=', UnitStatus::Confirmed->value)))
            ->orWhere(static fn (Builder $departures) => $departures
                ->where('type', AuditExceptionType::OverdueDeparture->value)
                ->whereHas('unit', static fn ($units) => $units->where('status', '!=', UnitStatus::CheckedIn->value)));
    }
}
