<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Enums\Platform\SupportReason;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property int $actor_id
 * @property int $staff_user_id
 * @property SupportReason $reason
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property-read User $staff
 * @property-read Property $property
 */
#[Fillable(['property_id', 'actor_id', 'staff_user_id', 'reason', 'started_at', 'ended_at'])]
final class SupportAccessSession extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';

    public $timestamps = false;

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<User, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'actor_id' => 'integer',
            'staff_user_id' => 'integer',
            'reason' => SupportReason::class,
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }
}
