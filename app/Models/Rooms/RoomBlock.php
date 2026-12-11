<?php

declare(strict_types=1);

namespace App\Models\Rooms;

use App\Enums\Rooms\RoomBlockReason;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\Rooms\RoomBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Takes a room, or one bed of it, out of sale from `starts_on` to `ends_on` (both nights
 * included). Only a block with a null `completed_at` still counts.
 *
 * @property int $id
 * @property int $property_id
 * @property int $room_id
 * @property int|null $bed_id
 * @property RoomBlockReason $reason
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string|null $notes
 * @property int $created_by
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['reason', 'starts_on', 'ends_on', 'notes'])]
final class RoomBlock extends Model
{
    /** @use HasFactory<RoomBlockFactory> */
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
     * @return BelongsTo<Bed, $this>
     */
    public function bed(): BelongsTo
    {
        return $this->belongsTo(Bed::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Blocks that still count: not ended early.
     *
     * @param  Builder<RoomBlock>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('room_blocks.completed_at');
    }

    /**
     * Blocks that share at least one night with the given nights.
     *
     * @param  Builder<RoomBlock>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface|string $startsOn, CarbonInterface|string $endsOn): void
    {
        $query->whereDate('room_blocks.starts_on', '<=', $endsOn)
            ->whereDate('room_blocks.ends_on', '>=', $startsOn);
    }

    /**
     * Open blocks that still cover today or a later night.
     *
     * @param  Builder<RoomBlock>  $query
     */
    public function scopeCurrentOrUpcoming(Builder $query, CarbonInterface|string $today): void
    {
        $query->open()->whereDate('room_blocks.ends_on', '>=', $today);
    }

    /**
     * Blocks that are over: ended early, or their last night was before today.
     *
     * @param  Builder<RoomBlock>  $query
     */
    public function scopePast(Builder $query, CarbonInterface|string $today): void
    {
        $query->where(static function (Builder $query) use ($today): void {
            $query->whereNotNull('room_blocks.completed_at')
                ->orWhereDate('room_blocks.ends_on', '<', $today);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'room_id' => 'integer',
            'bed_id' => 'integer',
            'reason' => RoomBlockReason::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'created_by' => 'integer',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
