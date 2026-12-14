<?php

declare(strict_types=1);

namespace App\Models\DoorLocks;

use App\Models\Rooms\Room;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property int $provider_lock_id
 * @property int|null $room_id
 * @property string $name
 * @property bool $has_gateway
 * @property bool $available
 * @property int|null $battery_percent
 */
#[Fillable(['property_id', 'room_id', 'provider_lock_id', 'name', 'has_gateway', 'available', 'battery_percent'])]
final class DoorLock extends Model
{
    protected function casts(): array
    {
        return ['has_gateway' => 'boolean', 'available' => 'boolean'];
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
