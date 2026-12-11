<?php

declare(strict_types=1);

namespace App\Models\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Rooms\BedStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The housekeeping state of one dorm bed. Every bed has exactly one row, created with the bed.
 *
 * @property int $id
 * @property int $bed_id
 * @property HousekeepingStatus $status
 * @property int|null $last_changed_by
 * @property CarbonImmutable|null $last_changed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['status', 'last_changed_by', 'last_changed_at'])]
final class BedStatus extends Model
{
    /** @use HasFactory<BedStatusFactory> */
    use HasFactory;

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
    public function lastChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_changed_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bed_id' => 'integer',
            'status' => HousekeepingStatus::class,
            'last_changed_by' => 'integer',
            'last_changed_at' => 'immutable_datetime',
        ];
    }
}
