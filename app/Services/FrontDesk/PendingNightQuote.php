<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\FrontDesk\UnitPendingLineData;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Services\Reservations\ScheduledFolioRows;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Computes pending business-date night and add-on lines while the night audit is pending.
 */
final class PendingNightQuote
{
    public function __construct(
        private StayDay $stayDay,
        private ScheduledFolioRows $scheduledFolioRows,
        private CheckOutSettlement $checkOutSettlement,
    ) {}

    public function applies(ReservationUnit $unit, CarbonImmutable $businessDate): bool
    {
        return $unit->status === UnitStatus::CheckedIn
            && $this->stayDay->isAuditPending($unit->property, $businessDate)
            && $unit->nights()->whereDate('date', $businessDate->toDateString())->exists();
    }

    /**
     * @return list<UnitPendingLineData>
     */
    public function lines(ReservationUnit $unit, CarbonImmutable $businessDate): array
    {
        if (! $this->applies($unit, $businessDate)) {
            return [];
        }

        $date = $businessDate->toDateString();
        $property = $unit->property()->with('settings')->firstOrFail();
        $reservation = Reservation::query()->where('property_id', $unit->property_id)->with('booker')->findOrFail($unit->reservation_id);
        $own = $this->checkOutSettlement->folios($unit)->modelKeys();
        $addOnIds = UnitAddOn::query()
            ->where('reservation_unit_id', $unit->id)
            ->whereNull('folio_line_id')
            ->whereDate('service_date', $date)
            ->pluck('id')
            ->map(static fn (mixed $id): string => 'addon:'.(int) $id)
            ->all();

        $projection = $this->scheduledFolioRows->forReservation($property, $reservation, []);
        $lines = [];

        foreach ($projection->blocks as $block) {
            if ($block['unit'] !== $unit->id || $block['date'] !== $date || ($block['target'] !== null && ! in_array($block['target'], $own, true))) {
                continue;
            }

            foreach ($block['rows'] as $row) {
                $root = implode(':', array_slice(explode(':', $row->key), 0, 2));

                if (str_starts_with($root, 'addon:') && ! in_array($root, $addOnIds, true)) {
                    continue;
                }

                $lines[] = new UnitPendingLineData($row->description, $row->amount, $row->level);
            }
        }

        return $lines;
    }

    /**
     * @param  list<UnitPendingLineData>  $lines
     */
    public function total(array $lines): BigDecimal
    {
        return array_reduce(
            $lines,
            static fn (BigDecimal $sum, UnitPendingLineData $line): BigDecimal => $sum->plus($line->amount),
            BigDecimal::zero(),
        );
    }

    public function isOverdue(ReservationUnit $unit, CarbonImmutable $businessDate): bool
    {
        return $unit->status === UnitStatus::CheckedIn
            && $unit->stay_type !== StayType::DayUse
            && $unit->departure_date->toDateString() === $businessDate->toDateString()
            && $this->stayDay->isAuditPending($unit->property, $businessDate);
    }
}
