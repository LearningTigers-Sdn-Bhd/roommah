<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Events\FrontDesk\StayCheckedOut;
use App\Events\FrontDesk\StayCheckInUndone;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\UndoCheckInRule;
use Illuminate\Support\Facades\DB;

/**
 * Restores a CheckedIn unit to Confirmed during the same open business date when no night/day-use has posted.
 * Preserves immutable ledger history and room/bed assignments.
 */
final class UndoCheckIn
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private UndoCheckInRule $undoCheckInRule,
        private SyncReservationStatus $syncReservationStatus,
    ) {}

    public function __invoke(User $actor, ReservationUnit $unit, string $reason): UnitStayResult
    {
        return DB::transaction(function () use ($actor, $unit, $reason): UnitStayResult {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

            if (! $locked->status->canUndoCheckIn()) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
            }

            $businessDate = $this->currentBusinessDate->get($locked->property);

            if ($businessDate === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $reason = trim($reason);

            if ($reason === '') {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_REASON_REQUIRED);
            }

            $refusal = $this->undoCheckInRule->refusal($locked, $businessDate);

            if ($refusal !== null) {
                return UnitStayResult::refused($refusal);
            }

            $checkedInAt = $locked->checked_in_at;
            $locked->status = UnitStatus::Confirmed;
            $locked->checked_in_at = null;
            $locked->save();

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_check_in_undone')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'reason' => $reason,
                    'checked_in_at' => $checkedInAt?->toIso8601String(),
                    'business_date' => $businessDate->date->toDateString(),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Check-in undone');

            ($this->syncReservationStatus)($locked->reservation);

            StayCheckInUndone::dispatch($locked->property_id, $locked->id);
            StayCheckedOut::dispatch($locked->property_id, $locked->id);

            return UnitStayResult::done($locked);
        });
    }
}
