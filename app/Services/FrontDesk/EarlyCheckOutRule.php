<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;

final class EarlyCheckOutRule
{
    public function __construct(private StayDay $stayDay) {}

    public function refusal(ReservationUnit $unit, string $businessDate, bool $leftYesterday = false): ?string
    {
        if ($unit->status !== UnitStatus::CheckedIn) {
            return UnitStayResult::REFUSAL_INVALID_STATUS;
        }

        $property = $unit->loadMissing('property.settings')->property;
        $business = CarbonImmutable::parse($businessDate);
        $pending = $this->stayDay->isAuditPending($property, $business);

        if ($leftYesterday && ! $pending) {
            return UnitStayResult::REFUSAL_LEFT_YESTERDAY_UNAVAILABLE;
        }

        if ($leftYesterday && $this->isNightPosted($unit, $businessDate)) {
            return UnitStayResult::REFUSAL_LEFT_YESTERDAY_UNAVAILABLE;
        }

        $newDeparture = $this->newDeparture($property, $business, $leftYesterday)->toDateString();

        if ($leftYesterday ? $businessDate >= $unit->departure_date->toDateString() : $newDeparture >= $unit->departure_date->toDateString()) {
            return UnitStayResult::REFUSAL_NOT_EARLY;
        }

        if ($newDeparture <= $unit->arrival_date->toDateString()) {
            return UnitStayResult::REFUSAL_ARRIVED_TODAY;
        }

        if ($this->stayDay->isAuditOverdue($property, $business)) {
            return UnitStayResult::REFUSAL_NIGHT_AUDIT_PENDING;
        }

        return null;
    }

    public function isOffered(ReservationUnit $unit, string $businessDate, bool $leftYesterday = false): bool
    {
        return $this->refusal($unit, $businessDate, $leftYesterday) === null;
    }

    public function newDeparture(Property $property, CarbonImmutable $businessDate, bool $leftYesterday = false): CarbonImmutable
    {
        return $leftYesterday ? $businessDate : $this->stayDay->forCheckOut($property, $businessDate);
    }

    private function isNightPosted(ReservationUnit $unit, string $businessDate): bool
    {
        $nightId = $unit->nights()->whereDate('date', $businessDate)->value('id');

        return $nightId !== null && FolioLine::query()
            ->where('property_id', $unit->property_id)
            ->where('idempotency_key', 'night:'.$nightId)
            ->exists();
    }
}
