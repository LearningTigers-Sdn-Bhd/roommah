<?php

declare(strict_types=1);

namespace App\Models\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Models\Platform\Amenity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Registration\TermsDocument;
use Carbon\CarbonImmutable;
use Database\Factories\Rooms\RoomTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * What a property sells: a room or a bed. It has no price; prices live in daily rates.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property string|null $print_label The short label printed on the House status report. Null: the initials of the name.
 * @property string|null $description
 * @property SellUnit $sell_unit
 * @property int $max_adults
 * @property int $max_children
 * @property int $base_occupancy Guests included in a PerRoom price.
 * @property bool $smoking_allowed
 * @property bool $pets_allowed
 * @property int|null $terms_document_id
 * @property int $position
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable([
    'name', 'print_label', 'description', 'sell_unit', 'max_adults', 'max_children',
    'base_occupancy', 'smoking_allowed', 'pets_allowed', 'terms_document_id', 'position', 'archived_at',
])]
final class RoomType extends Model implements HasMedia
{
    /** @use HasFactory<RoomTypeFactory> */
    use HasFactory, InteractsWithMedia;

    public const string PHOTOS = 'photos';

    public const int PHOTO_LIMIT = 10;

    public const int PHOTO_MAX_KB = 5120;

    public const array PHOTO_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const int MAX_ADULTS = 50;

    public const int MAX_CHILDREN = 50;

    /**
     * Photos are private until the booking engine publishes them, so they live on the media disk.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTOS)
            ->acceptsMimeTypes(self::PHOTO_MIME_TYPES)
            ->useDisk((string) config('media-library.disk_name', 'local'));
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<TermsDocument, $this>
     */
    public function termsDocument(): BelongsTo
    {
        return $this->belongsTo(TermsDocument::class, 'terms_document_id');
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return BelongsToMany<Amenity, $this>
     */
    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'room_type_amenities');
    }

    /**
     * @return BelongsToMany<RatePlan, $this>
     */
    public function ratePlans(): BelongsToMany
    {
        return $this->belongsToMany(RatePlan::class, 'rate_plan_room_types')->withTimestamps();
    }

    /**
     * @param  Builder<RoomType>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @param  Builder<RoomType>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /**
     * Whether one room of this type is sold one bed at a time.
     */
    public function sellsBeds(): bool
    {
        return $this->sell_unit === SellUnit::Bed;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sell_unit' => SellUnit::class,
            'max_adults' => 'integer',
            'max_children' => 'integer',
            'base_occupancy' => 'integer',
            'smoking_allowed' => 'boolean',
            'pets_allowed' => 'boolean',
            'terms_document_id' => 'integer',
            'position' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
