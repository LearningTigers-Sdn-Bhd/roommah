<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $room_type_id
 * @property int $rate_plan_id
 * @property int $adults
 * @property CarbonImmutable $arrival_date
 * @property CarbonImmutable $departure_date
 * @property CarbonImmutable $expires_at
 */
#[Fillable(['property_id', 'room_type_id', 'rate_plan_id', 'token_hash', 'arrival_date', 'departure_date', 'adults', 'expires_at'])]
#[Hidden(['token_hash'])]
final class ConciergeQuote extends Model
{
    /** @return HasMany<ConciergeQuoteChild, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(ConciergeQuoteChild::class)->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['arrival_date' => 'immutable_date', 'departure_date' => 'immutable_date', 'expires_at' => 'immutable_datetime'];
    }
}
