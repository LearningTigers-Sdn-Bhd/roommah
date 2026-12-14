<?php

declare(strict_types=1);

namespace App\Models\Owners;

use App\Models\Property\Property;
use App\Models\Rooms\Room;
use Carbon\CarbonImmutable;
use Database\Factories\Owners\RoomOwnerContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The dated link of one room to one unit owner. Both ends are inclusive and a null end is ongoing.
 *
 * @property int $id
 * @property int $property_id
 * @property int $room_id
 * @property int $unit_owner_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property string $owner_share_percent
 */
#[Fillable(['property_id', 'room_id', 'unit_owner_id', 'starts_on', 'ends_on', 'owner_share_percent'])]
final class RoomOwnerContract extends Model
{
    /** @use HasFactory<RoomOwnerContractFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<UnitOwner, $this>
     */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }

    /**
     * Contracts whose window contains the date.
     *
     * @param  Builder<RoomOwnerContract>  $query
     */
    public function scopeCurrent(Builder $query, CarbonImmutable $date): void
    {
        $query->whereDate('starts_on', '<=', $date->toDateString())
            ->where(fn (Builder $ends) => $ends->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date->toDateString()));
    }

    /**
     * Contracts that are not over on the date: ongoing, or ending on it or later.
     *
     * @param  Builder<RoomOwnerContract>  $query
     */
    public function scopeNotEndedBefore(Builder $query, CarbonImmutable $date): void
    {
        $query->where(fn (Builder $ends) => $ends->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date->toDateString()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'room_id' => 'integer',
            'unit_owner_id' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'owner_share_percent' => 'decimal:2',
        ];
    }
}
