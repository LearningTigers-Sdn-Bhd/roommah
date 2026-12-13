<?php

declare(strict_types=1);

namespace App\Models\Registration;

use App\Enums\Registration\TermsDocumentKind;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Database\Factories\Registration\TermsDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named set of registration terms (or confirmation letter) owned by a property.
 *
 * @property int $id
 * @property int $property_id
 * @property TermsDocumentKind $kind
 * @property string $name
 * @property bool $is_default
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read int $room_types_count
 * @property-read Property $property
 * @property-read Collection<int, RegistrationCardTerms> $versions
 */
#[Fillable(['kind', 'name', 'is_default'])]
final class TermsDocument extends Model
{
    /** @use HasFactory<TermsDocumentFactory> */
    use HasFactory;

    /**
     * @param  Builder<TermsDocument>  $query
     */
    public function scopeOfKind(Builder $query, TermsDocumentKind $kind): void
    {
        $query->where('kind', $kind->value);
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany<RegistrationCardTerms, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(RegistrationCardTerms::class);
    }

    /**
     * @return HasMany<RoomType, $this>
     */
    public function roomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class, 'terms_document_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'kind' => TermsDocumentKind::class,
            'is_default' => 'boolean',
        ];
    }
}
