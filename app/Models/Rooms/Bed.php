<?php

declare(strict_types=1);

namespace App\Models\Rooms;

use Carbon\CarbonImmutable;
use Database\Factories\Rooms\BedFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One sellable bed in a dorm room. It reaches its property through its room, so property_id
 * is stored once.
 *
 * @property int $id
 * @property int $room_id
 * @property string $label
 * @property int $position
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label', 'position'])]
final class Bed extends Model
{
    /** @use HasFactory<BedFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return HasOne<BedStatus, $this>
     */
    public function status(): HasOne
    {
        return $this->hasOne(BedStatus::class);
    }

    /**
     * @param  Builder<Bed>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @param  Builder<Bed>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'room_id' => 'integer',
            'position' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
