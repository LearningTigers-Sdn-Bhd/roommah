<?php

declare(strict_types=1);

namespace App\Models\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Rooms\RoomStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The housekeeping state of one room. Every room has exactly one row, created with the room.
 * The room reaches its property through `room`, so no property_id is stored here.
 *
 * @property int $id
 * @property int $room_id
 * @property HousekeepingStatus $status
 * @property int|null $last_changed_by
 * @property CarbonImmutable|null $last_changed_at
 * @property int|null $assigned_to
 * @property bool $is_priority
 * @property CarbonImmutable|null $do_not_disturb_on
 * @property string|null $priority_note
 * @property bool $needs_maintenance
 * @property string|null $remark
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Room $room
 * @property-read User|null $assignee
 */
#[Fillable(['status', 'last_changed_by', 'last_changed_at', 'assigned_to', 'is_priority', 'priority_note', 'do_not_disturb_on', 'needs_maintenance', 'remark'])]
final class RoomStatus extends Model
{
    /** @use HasFactory<RoomStatusFactory> */
    use HasFactory;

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
    public function lastChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_changed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'room_id' => 'integer',
            'status' => HousekeepingStatus::class,
            'last_changed_by' => 'integer',
            'last_changed_at' => 'immutable_datetime',
            'assigned_to' => 'integer',
            'is_priority' => 'boolean',
            'do_not_disturb_on' => 'immutable_date',
            'needs_maintenance' => 'boolean',
        ];
    }
}
