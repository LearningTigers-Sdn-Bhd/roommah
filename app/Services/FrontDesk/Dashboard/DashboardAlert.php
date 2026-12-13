<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Dashboard;

use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use Carbon\CarbonImmutable;

/**
 * Evaluates business-date and night-audit alert state for the dashboard header.
 * Distinguishes open-on-time, pending (1 day behind calendar), overdue (>1 day behind), and missing business date.
 */
final class DashboardAlert
{
    public function __construct(private CurrentBusinessDate $currentBusinessDate) {}

    /**
     * @return array{
     *     business_date: string|null,
     *     calendar_date: string,
     *     audit_state: 'missing'|'current'|'pending'|'overdue',
     *     alert: array{severity: 'warning'|'danger', code: string, message: string}|null,
     * }
     */
    public function forProperty(Property $property): array
    {
        $property->loadMissing('settings');
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $calendarDate = CarbonImmutable::now($timeZone)->startOfDay();
        $businessDate = $this->currentBusinessDate->date($property);

        if ($businessDate === null) {
            return [
                'business_date' => null,
                'calendar_date' => $calendarDate->toDateString(),
                'audit_state' => 'missing',
                'alert' => [
                    'severity' => 'danger',
                    'code' => 'no_business_date',
                    'message' => (string) __('This property has no open business date yet.'),
                ],
            ];
        }

        $bdLocal = CarbonImmutable::parse($businessDate->toDateString(), $timeZone)->startOfDay();
        $daysBehind = (int) $bdLocal->diffInDays($calendarDate, false);

        if ($daysBehind > 1) {
            return [
                'business_date' => $businessDate->toDateString(),
                'calendar_date' => $calendarDate->toDateString(),
                'audit_state' => 'overdue',
                'alert' => [
                    'severity' => 'danger',
                    'code' => 'audit_overdue',
                    'message' => (string) __('The business date is :date. Run the night audit to catch up.', ['date' => $businessDate->format('j M')]),
                ],
            ];
        }

        if ($daysBehind === 1) {
            return [
                'business_date' => $businessDate->toDateString(),
                'calendar_date' => $calendarDate->toDateString(),
                'audit_state' => 'pending',
                'alert' => [
                    'severity' => 'warning',
                    'code' => 'audit_pending',
                    'message' => (string) __('Night audit for :date is pending.', ['date' => $businessDate->format('j M')]),
                ],
            ];
        }

        return [
            'business_date' => $businessDate->toDateString(),
            'calendar_date' => $calendarDate->toDateString(),
            'audit_state' => 'current',
            'alert' => null,
        ];
    }
}
