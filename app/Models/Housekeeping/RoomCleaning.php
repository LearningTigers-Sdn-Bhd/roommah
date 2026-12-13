<?php

declare(strict_types=1);

namespace App\Models\Housekeeping;

use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Housekeeping\RoomCleaningFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cleaning session for a room on a business date (IN/OUT times and housekeeper).
 *
 * @property int $id
 * @property int $property_id
 * @property int $room_id
 * @property CarbonImmutable $date
 * @property int $housekeeper_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read Room $room
 * @property-read User $housekeeper
 */
#[Fillable(['date', 'housekeeper_id', 'started_at', 'finished_at', 'created_by', 'updated_by'])]
final class RoomCleaning extends Model
{
    /** @use HasFactory<RoomCleaningFactory> */
    use HasFactory;

    public function durationMinutes(?CarbonImmutable $asOf = null): int
    {
        $end = $this->finished_at ?? $asOf ?? now();

        return max(0, (int) $this->started_at->diffInMinutes($end, false));
    }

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
     * @return BelongsTo<User, $this>
     */
    public function housekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'housekeeper_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'room_id' => 'integer',
            'date' => 'immutable_date',
            'housekeeper_id' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
