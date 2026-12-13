<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Enums\Reservations\StayType;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use Illuminate\Support\Facades\DB;

/**
 * Determines whether a CheckedIn unit's check-in may be undone on the current open business date.
 */
final class UndoCheckInRule
{
    public function refusal(ReservationUnit $unit, BusinessDate $businessDate): ?string
    {
        if (! $unit->status->canUndoCheckIn()) {
            return UnitStayResult::REFUSAL_INVALID_STATUS;
        }

        if ($unit->checked_in_at === null || $unit->checked_in_at->lt($businessDate->opened_at)) {
            return UnitStayResult::REFUSAL_UNDO_TOO_LATE;
        }

        if ($unit->stay_type === StayType::DayUse || $this->hasPostedNight($unit)) {
            return UnitStayResult::REFUSAL_NIGHT_POSTED;
        }

        return null;
    }

    public function isOffered(ReservationUnit $unit, BusinessDate $businessDate): bool
    {
        return $this->refusal($unit, $businessDate) === null;
    }

    private function hasPostedNight(ReservationUnit $unit): bool
    {
        $dayUse = 'dayuse:'.$unit->id;

        return FolioLine::query()
            ->where('property_id', $unit->property_id)
            ->where(static fn ($lines) => $lines
                ->where('idempotency_key', $dayUse)
                ->orWhere('idempotency_key', 'like', $dayUse.':%')
                ->orWhereExists(static fn ($nights) => $nights
                    ->select(DB::raw(1))
                    ->from('unit_nights')
                    ->where('unit_nights.reservation_unit_id', $unit->id)
                    ->whereRaw("(folio_lines.idempotency_key = 'night:' || unit_nights.id or folio_lines.idempotency_key like 'night:' || unit_nights.id || ':%')")))
            ->exists();
    }
}
