<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Services\FrontDesk\FrontDeskRefusals;

final class AuditExceptionAdvice
{
    public function __construct(private FrontDeskRefusals $refusals) {}

    public function message(string $code): string
    {
        return match ($code) {
            'overdue_departure_blocked' => __('Check out the guest or extend the stay manually.'),
            'departure_date_passed' => __('Check out the guest. A date that has closed cannot be extended by night audit.'),
            'day_use_not_extended' => __('Check out the day-use guest. The booking cannot extend overnight.'),
            'facility_booking_tentative' => __('The booking is still Tentative, so it was not charged. Confirm it, then post it, or cancel it.'),
            'folio_not_open' => __('The folio was closed, so the facility could not be charged. Reopen it, then post the booking.'),
            'unexpected_error' => __('Review the stay and folio before resolving this exception.'),
            default => $this->refusals->message($code),
        };
    }
}
