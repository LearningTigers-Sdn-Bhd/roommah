<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Rooms\SellUnit;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one place that decides which rows belong to an owner. Statements, forecasts and the owner portal all read through
 * it, so the window rule is written once: a night dated `d` belongs to an ownership when `starts_on <= d` and
 * (`ends_on` is null or `d <= ends_on`). The exclusion constraint on `room_owner_contracts` gives a night at most one
 * owner, so these joins never double a row. Nothing here joins a guest, folio, payment or reservation code.
 */
final class UnitOwnerScope
{
    /** @var Collection<int, RoomOwnerContract>|null */
    private ?Collection $contracts = null;

    private function __construct(private readonly UnitOwner $owner) {}

    public static function forOwner(UnitOwner $owner): self
    {
        return new self($owner);
    }

    public function owner(): UnitOwner
    {
        return $this->owner;
    }

    public function propertyId(): int
    {
        return $this->owner->property_id;
    }

    /**
     * Every ownership of the owner, oldest first, on rooms that sell as a whole room.
     *
     * @return Collection<int, RoomOwnerContract>
     */
    public function contracts(): Collection
    {
        return $this->contracts ??= self::contractsFor($this->owner->property_id, [$this->owner->id]);
    }

    /**
     * @return list<int>
     */
    public function roomIds(): array
    {
        return array_values($this->contracts()->pluck('room_id')->unique()->map(intval(...))->all());
    }

    public function ownsRoom(int $roomId): bool
    {
        return in_array($roomId, $this->roomIds(), true);
    }

    public function nights(): Builder
    {
        return self::nightsFor($this->owner->property_id, [$this->owner->id]);
    }

    /**
     * Room blocks that are not ended, on the owner's rooms, overlapping an ownership window. A block can reach past the
     * window, so callers clip it to the dates they show. The builder selects nothing.
     */
    public function blocks(): Builder
    {
        return DB::table('room_blocks')
            ->join('room_owner_contracts', fn (JoinClause $join) => $join
                ->on('room_owner_contracts.room_id', '=', 'room_blocks.room_id')
                ->where('room_owner_contracts.unit_owner_id', $this->owner->id)
                ->where('room_owner_contracts.property_id', $this->owner->property_id)
                ->whereColumn('room_blocks.ends_on', '>=', 'room_owner_contracts.starts_on')
                ->where(fn ($ends) => $ends->whereNull('room_owner_contracts.ends_on')->orWhereColumn('room_blocks.starts_on', '<=', 'room_owner_contracts.ends_on')))
            ->where('room_blocks.property_id', $this->owner->property_id)
            ->whereIn('room_blocks.room_id', self::wholeRoomIds($this->owner->property_id))
            ->whereNull('room_blocks.bed_id')
            ->whereNull('room_blocks.completed_at');
    }

    /**
     * Rooms whose room type sells the whole room. Bed room types are never shown to an owner.
     */
    private static function wholeRoomIds(int $propertyId): Builder
    {
        return DB::table('rooms')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->where('rooms.property_id', $propertyId)
            ->where('room_types.sell_unit', SellUnit::Room->value)
            ->select('rooms.id');
    }

    /**
     * Ownerships of the given owners, optionally only those that touch a month. Rooms of bed room types never count.
     *
     * @param  list<int>  $ownerIds
     * @return Collection<int, RoomOwnerContract>
     */
    public static function contractsFor(int $propertyId, array $ownerIds, ?CarbonImmutable $month = null): Collection
    {
        return RoomOwnerContract::query()
            ->where('property_id', $propertyId)
            ->whereIntegerInRaw('unit_owner_id', $ownerIds)
            ->when($month instanceof CarbonImmutable, fn ($query) => $query
                ->whereDate('starts_on', '<=', $month->endOfMonth()->toDateString())
                ->where(fn ($ends) => $ends->whereNull('ends_on')->orWhereDate('ends_on', '>=', $month->startOfMonth()->toDateString())))
            ->whereHas('room', fn ($rooms) => $rooms->where('property_id', $propertyId)
                ->whereHas('roomType', fn ($types) => $types->where('property_id', $propertyId)->where('sell_unit', SellUnit::Room->value)))
            ->with(['room:id,property_id,room_type_id,number', 'room.roomType:id,property_id,name'])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * Unit nights inside an ownership window of the given owners, on units that are Confirmed, Checked in or Checked
     * out. The builder selects nothing: callers pick explicit columns and never a guest column.
     *
     * @param  list<int>  $ownerIds
     */
    public static function nightsFor(int $propertyId, array $ownerIds): Builder
    {
        return DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->join('room_owner_contracts', fn (JoinClause $join) => $join
                ->on('room_owner_contracts.room_id', '=', 'unit_nights.room_id')
                ->where('room_owner_contracts.property_id', $propertyId)
                ->whereIn('room_owner_contracts.unit_owner_id', $ownerIds)
                ->whereColumn('unit_nights.date', '>=', 'room_owner_contracts.starts_on')
                ->where(fn ($ends) => $ends->whereNull('room_owner_contracts.ends_on')->orWhereColumn('unit_nights.date', '<=', 'room_owner_contracts.ends_on')))
            ->where('reservation_units.property_id', $propertyId)
            ->whereIn('reservation_units.status', OwnerNightStatuses::VISIBLE)
            ->whereIn('unit_nights.room_id', self::wholeRoomIds($propertyId));
    }
}
