<?php

declare(strict_types=1);

namespace App\Data\Reports;

use App\Services\Reports\Money;

/** Keep the inputs to weighted totals off the public page and export. */
final readonly class BookingPerformanceRow implements ReportRow
{
    /** @param list<string> $bookingIds */
    public function __construct(
        public string $key,
        private string $label,
        public array $bookingIds,
        public int $nights,
        public string $revenue,
        public int $paidNights,
        public int $leadDays,
        public int $leadUnits,
    ) {}

    public function values(): array
    {
        return [
            'group' => $this->label,
            'bookings' => count($this->bookingIds),
            'room_nights' => $this->nights,
            'revenue' => $this->revenue,
            'adr' => Money::perUnit($this->revenue, $this->paidNights),
            'lead_time' => $this->leadUnits === 0 ? '' : (int) round($this->leadDays / $this->leadUnits),
        ];
    }

    public function cells(): array
    {
        $cells = array_map(strval(...), $this->values());

        if ($cells['lead_time'] === '') {
            $cells['lead_time'] = '—';
        }

        return $cells;
    }
}
