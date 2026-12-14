<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Enums\Reservations\BookingSourceIcon;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\SwatchColor;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Reservations\BookingSourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Where a property's bookings come from. The type carries the rules; nothing branches on the name.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property BookingSourceType $type
 * @property int|null $ota_channel_id
 * @property bool $is_system
 * @property bool $is_active
 * @property int $sort_order
 * @property BookingSourceIcon|null $badge_icon
 * @property string|null $badge_letters
 * @property SwatchColor $badge_color
 * @property string $ota_commission_percent
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable([
    'name', 'type', 'ota_channel_id', 'is_active', 'sort_order', 'badge_icon', 'badge_letters', 'badge_color',
    'ota_commission_percent',
])]
final class BookingSource extends Model
{
    /** @use HasFactory<BookingSourceFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BookingSourceType::class,
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'ota_commission_percent' => 'decimal:2',
            'badge_icon' => BookingSourceIcon::class,
            'badge_color' => SwatchColor::class,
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
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('is_system')->orderBy('sort_order')->orderBy('id');
    }
}
