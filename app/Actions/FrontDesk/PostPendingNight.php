<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\PostRoomCharges;
use App\Actions\Folio\PostScheduledAddOns;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\PendingNightQuote;
use Carbon\CarbonImmutable;

/**
 * Posts the pending business-date night and scheduled add-ons once while night audit is pending.
 */
final class PostPendingNight
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PendingNightQuote $pendingNightQuote,
        private PostRoomCharges $postRoomCharges,
        private PostScheduledAddOns $postScheduledAddOns,
    ) {}

    /**
     * @return list<FolioLine>
     */
    public function __invoke(?User $actor, ReservationUnit $unit, bool $sameDayLeaver = false): array
    {
        $property = $unit->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);

        $applies = $businessDate !== null && ($sameDayLeaver
            ? $unit->status === UnitStatus::CheckedIn && $unit->nights()->whereDate('date', $businessDate->toDateString())->exists()
            : $this->pendingNightQuote->applies($unit, $businessDate));

        if (! $applies) {
            return [];
        }

        /** @var CarbonImmutable $businessDate */
        $written = [];
        $night = ($this->postRoomCharges)($actor, $unit, $businessDate);

        if ($night->isRefused()) {
            throw new UnitStayRefused(UnitStayResult::refused((string) $night->refusal));
        }

        if (! $night->replayed) {
            array_push($written, ...$night->lines);
        }

        $addOnIds = UnitAddOn::query()
            ->where('reservation_unit_id', $unit->id)
            ->whereNull('folio_line_id')
            ->whereDate('service_date', $businessDate->toDateString())
            ->orderBy('id')
            ->pluck('id');

        foreach ($addOnIds as $addOnId) {
            $posted = $this->postScheduledAddOns->post($actor, $property, (int) $addOnId, $businessDate);

            if ($posted->isRefused()) {
                throw new UnitStayRefused(UnitStayResult::refused((string) $posted->refusal));
            }

            if (! $posted->replayed) {
                array_push($written, ...$posted->lines);
            }
        }

        return $written;
    }
}
