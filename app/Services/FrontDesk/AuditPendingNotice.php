<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\FrontDesk\UnitAuditPendingData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use Carbon\CarbonImmutable;

final class AuditPendingNotice
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private StayDay $stayDay,
    ) {}

    public function block(Property $property, ?string $notice = null): ?UnitAuditPendingData
    {
        $current = $this->currentBusinessDate->get($property);

        if ($current === null) {
            return null;
        }

        $businessDate = CarbonImmutable::parse($current->date->toDateString());

        if (! $this->stayDay->isAuditPending($property, $businessDate)) {
            return null;
        }

        return new UnitAuditPendingData(
            businessDate: $businessDate->format('j M'),
            calendarDate: $businessDate->addDay()->format('j M'),
            auditing: $current->status === BusinessDateStatus::Auditing,
            notice: $notice,
        );
    }

    /**
     * @param  list<CarbonImmutable>  $dates
     */
    public function dates(array $dates): string
    {
        $names = array_map(static fn (CarbonImmutable $date): string => $date->format('j M'), $dates);
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names).' and '.$last;
    }
}
