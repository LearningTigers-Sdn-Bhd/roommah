<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\StayType;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Folio\Folio;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\RoomBlock;
use App\Services\Folio\Contracts\FolioLock;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Determines whether a CheckedOut unit's check-out may be undone safely (same open business date,
 * room/bed not occupied or blocked, and closed folios not locked by FolioLock).
 */
final class UndoCheckOutRule
{
    public function __construct(private FolioLock $folioLock) {}

    public function refusal(ReservationUnit $unit, BusinessDate $businessDate): ?string
    {
        if (! $unit->status->canUndoCheckOut()) {
            return UnitStayResult::REFUSAL_INVALID_STATUS;
        }

        if ($unit->checked_out_at === null || $unit->checked_out_at->lt($businessDate->opened_at)) {
            return UnitStayResult::REFUSAL_UNDO_TOO_LATE;
        }

        if ($this->isTakenOrBlocked($unit, $businessDate->date->toDateString())) {
            return UnitStayResult::REFUSAL_ROOM_TAKEN;
        }

        if ($this->foliosToReopen($unit)->contains(fn (Folio $folio): bool => $this->folioLock->lockReason($folio) !== null)) {
            return UnitStayResult::REFUSAL_FOLIO_LOCKED;
        }

        return null;
    }

    public function isOffered(ReservationUnit $unit, BusinessDate $businessDate): bool
    {
        return $this->refusal($unit, $businessDate) === null;
    }

    /**
     * @return EloquentCollection<int, Folio>
     */
    public function foliosToReopen(ReservationUnit $unit): EloquentCollection
    {
        return Folio::query()
            ->where('property_id', $unit->property_id)
            ->where('reservation_unit_id', $unit->id)
            ->where('type', FolioType::Unit->value)
            ->where('status', FolioStatus::Closed->value)
            ->where('closed_at', '>=', $unit->checked_out_at)
            ->orderBy('id')
            ->get();
    }

    private function isTakenOrBlocked(ReservationUnit $unit, string $today): bool
    {
        if ($unit->stay_type === StayType::DayUse) {
            $block = $unit->dayUse()->first();

            if ($block?->room_id === null) {
                return false;
            }

            $date = $block->date->toDateString();

            return UnitDayUse::query()
                ->where('room_id', $block->room_id)
                ->whereDate('date', $date)
                ->whereNull('released_at')
                ->where('reservation_unit_id', '!=', $unit->id)
                ->exists()
                || UnitNight::query()
                    ->where('room_id', $block->room_id)
                    ->whereDate('date', $date)
                    ->where('reservation_unit_id', '!=', $unit->id)
                    ->exists()
                || $this->hasActiveBlock($unit->property_id, $block->room_id, null, $date);
        }

        $last = $unit->nights()
            ->whereDate('date', '<=', $today)
            ->where(static fn ($q) => $q->whereNotNull('room_id')->orWhereNotNull('bed_id'))
            ->orderByDesc('date')
            ->first();

        if ($last === null) {
            return false;
        }

        $held = UnitNight::query()
            ->whereDate('date', $today)
            ->where('reservation_unit_id', '!=', $unit->id);

        if ($last->bed_id !== null) {
            $roomId = (int) Bed::query()->whereKey($last->bed_id)->value('room_id');
            $held->where(static fn ($q) => $q->where('bed_id', $last->bed_id)->orWhere('room_id', $roomId));

            return $held->exists() || $this->hasActiveBlock($unit->property_id, $roomId, $last->bed_id, $today);
        }

        return $held->where('room_id', $last->room_id)->exists()
            || ($last->room_id !== null && $this->hasActiveBlock($unit->property_id, $last->room_id, null, $today));
    }

    private function hasActiveBlock(int $propertyId, int $roomId, ?int $bedId, string $date): bool
    {
        return RoomBlock::query()
            ->where('property_id', $propertyId)
            ->where('room_id', $roomId)
            ->whereNull('completed_at')
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date)
            ->when(
                $bedId !== null,
                static fn ($q) => $q->where(static fn ($b) => $b->whereNull('bed_id')->orWhere('bed_id', $bedId)),
            )
            ->exists();
    }
}
