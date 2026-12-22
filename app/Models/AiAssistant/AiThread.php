<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use App\Enums\AiAssistant\AiPlace;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property int $property_id
 * @property int|null $reservation_unit_id
 * @property AiPlace $place
 * @property CarbonImmutable|null $escalated_at
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $closed_at
 * @property int|null $turns_count
 */
#[Fillable(['property_id', 'reservation_unit_id', 'place', 'owner_hash', 'escalated_at', 'resolved_at', 'resolved_by', 'closed_at'])]
#[Hidden(['owner_hash'])]
final class AiThread extends Model
{
    use HasUuids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['place' => AiPlace::class, 'escalated_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<ReservationUnit, $this> */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** @return HasMany<AiTurn, $this> */
    public function turns(): HasMany
    {
        return $this->hasMany(AiTurn::class);
    }

    /** @return HasOne<AiTurn, $this> */
    public function latestTurn(): HasOne
    {
        return $this->hasOne(AiTurn::class)->latestOfMany();
    }
}
