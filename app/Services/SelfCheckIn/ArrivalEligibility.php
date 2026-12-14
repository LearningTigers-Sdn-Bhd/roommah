<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\ReservationUnit;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Folio\OpenBusinessDate;
use App\Services\FrontDesk\CheckInGuards;
use App\Services\FrontDesk\StayDay;
use Carbon\CarbonImmutable;

final class ArrivalEligibility
{
    public function __construct(
        private readonly StayAccess $access,
        private readonly CurrentBusinessDate $currentBusinessDate,
        private readonly OpenBusinessDate $openBusinessDate,
        private readonly PropertyToday $today,
        private readonly StayDay $stayDay,
        private readonly CheckInGuards $guards,
        private readonly StayRegistration $registration,
        private readonly SelfCheckInPayment $payment,
    ) {}

    /** When $forUpdate is true, the caller already holds the stay lock inside a transaction. */
    public function refusal(ReservationUnit $unit, bool $forUpdate = false): ?string
    {
        if ($unit->status !== UnitStatus::Confirmed) {
            return 'self_check_in_unavailable';
        }

        $property = $unit->loadMissing('property.settings')->property;
        if (! $this->access->enabled($property)) {
            return 'self_check_in_unavailable';
        }

        if ($forUpdate) {
            $businessDate = $this->openBusinessDate->lockForProperty($property->id);
        } else {
            $current = $this->currentBusinessDate->get($property);
            $businessDate = $current?->status === BusinessDateStatus::Open ? $current->date : null;
        }

        if ($businessDate === null || $this->stayDay->isAuditOverdue($property, $businessDate)) {
            return 'business_date_closed';
        }

        $now = $this->today->now($property);
        if ($businessDate->toDateString() > $now->toDateString()) {
            return 'business_date_closed';
        }

        $day = $this->stayDay->forCheckIn($unit, $businessDate)->toDateString();
        $arrival = $unit->arrival_date->toDateString();
        $departure = $unit->departure_date->toDateString();
        if ($day < $arrival || $now->lt(CarbonImmutable::parse($arrival.' '.$unit->arrival_time, $now->getTimezone()))) {
            return 'arrival_too_early';
        }

        $stayEnded = $unit->stay_type === StayType::DayUse ? $day > $arrival : $day >= $departure;
        if ($stayEnded || $now->gte(CarbonImmutable::parse($departure.' '.$unit->departure_time, $now->getTimezone()))) {
            return 'arrival_too_late';
        }

        return $this->credentialsRefusal($unit);
    }

    public function credentialsRefusal(ReservationUnit $unit): ?string
    {
        $property = $unit->loadMissing('property.settings')->property;
        if (! $this->registration->identityReady($unit)) {
            return 'identity_required';
        }

        if ($this->guards->cardRequired($property)
            && (! $unit->guests()->where('is_primary', true)->exists() || $this->guards->missingCards($unit, $property) > 0)) {
            return 'registration_card_required';
        }

        if ($this->guards->needsNationality($unit)) {
            return 'nationality_required';
        }

        return $this->payment->shortfall($unit) === '0.00' ? null : 'payment_required';
    }
}
