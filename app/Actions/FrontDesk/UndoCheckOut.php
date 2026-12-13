<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\ReopenFolio;
use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\UndoCheckOutRule;
use Illuminate\Support\Facades\DB;

/**
 * Restores a CheckedOut unit to CheckedIn on the same open business date, rechecking room/bed
 * availability and blocks under lock and reopening eligible unit folios via ReopenFolio.
 */
final class UndoCheckOut
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private UndoCheckOutRule $undoCheckOutRule,
        private ReopenFolio $reopenFolio,
        private SyncReservationStatus $syncReservationStatus,
    ) {}

    public function __invoke(User $actor, ReservationUnit $unit, string $reason): UnitStayResult
    {
        try {
            return DB::transaction(function () use ($actor, $unit, $reason): UnitStayResult {
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);
                RoomType::query()->where('property_id', $locked->property_id)->lockForUpdate()->find($locked->room_type_id);

                if (! $locked->status->canUndoCheckOut()) {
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

                $refusal = $this->undoCheckOutRule->refusal($locked, $businessDate);

                if ($refusal !== null) {
                    return UnitStayResult::refused($refusal);
                }

                $checkedOutAt = $locked->checked_out_at;
                $folios = $this->undoCheckOutRule->foliosToReopen($locked);

                $locked->status = UnitStatus::CheckedIn;
                $locked->checked_out_at = null;
                $locked->save();

                if ($locked->stay_type === StayType::DayUse) {
                    $locked->dayUse()->update(['vacated_at' => null]);
                }

                foreach ($folios as $folio) {
                    $reopened = ($this->reopenFolio)($actor, $folio);

                    if ($reopened->isRefused()) {
                        throw new UnitStayRefused(UnitStayResult::refused((string) $reopened->refusal));
                    }
                }

                activity()
                    ->performedOn($locked->reservation)
                    ->causedBy($actor)
                    ->event('reservation.unit_check_out_undone')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'reservation_unit_id' => $locked->id,
                        'reason' => $reason,
                        'checked_out_at' => $checkedOutAt?->toIso8601String(),
                        'reopened_folio_ids' => $folios->modelKeys(),
                        'business_date' => $businessDate->date->toDateString(),
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Check-out undone');

                ($this->syncReservationStatus)($locked->reservation);

                return UnitStayResult::done($locked);
            });
        } catch (UnitStayRefused $refused) {
            return $refused->result;
        }
    }
}
