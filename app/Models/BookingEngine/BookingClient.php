<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use App\Enums\BookingEngine\BookingClientType;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\BookingEngine\BookingClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\Contracts\HasApiTokens as HasApiTokensContract;
use Laravel\Sanctum\HasApiTokens;

/**
 * An app that calls the booking engine API: the microsite or an owner's website. It owns its Sanctum token and has no
 * `Authenticatable` contract, so it is read with the guard's `user()`, never `id()`. Only an API only client has a
 * property.
 *
 * @property int $id
 * @property BookingClientType $type
 * @property int|null $property_id
 * @property string $name
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['type', 'property_id', 'name', 'last_used_at', 'revoked_at'])]
final class BookingClient extends Model implements HasApiTokensContract
{
    /** @use HasFactory<BookingClientFactory> */
    use HasApiTokens, HasFactory;

    public const string ABILITY_LISTING = 'booking:listing';

    public const string ABILITY_SITE = 'booking:site';

    public const string ABILITY_CONTENT = 'booking:content';

    public const string ABILITY_SEARCH = 'booking:search';

    public const string ABILITY_CHECKOUT = 'booking:checkout';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BookingClientType::class,
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany<BookingHold, $this>
     */
    public function holds(): HasMany
    {
        return $this->hasMany(BookingHold::class);
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }
}
