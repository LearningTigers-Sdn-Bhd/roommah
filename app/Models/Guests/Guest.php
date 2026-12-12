<?php

declare(strict_types=1);

namespace App\Models\Guests;

use App\Enums\Guests\Gender;
use App\Enums\Property\Locale;
use App\Models\Property\Property;
use App\Support\SearchPattern;
use Carbon\CarbonImmutable;
use Database\Factories\Guests\GuestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A guest of one property. Guests are never shared across properties.
 *
 * @property int $id
 * @property int $property_id
 * @property string $full_name
 * @property string $name_key
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $nationality_code
 * @property CarbonImmutable|null $date_of_birth
 * @property Gender|null $gender
 * @property Locale|null $preferred_locale
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $city
 * @property string|null $state
 * @property string|null $postal_code
 * @property string|null $country_code
 * @property bool $is_vip
 * @property CarbonImmutable|null $blacklisted_at
 * @property string|null $blacklist_reason
 * @property CarbonImmutable|null $marketing_consent_at
 * @property int|null $merged_into_id
 * @property CarbonImmutable|null $anonymized_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable([
    'full_name',
    'email',
    'phone',
    'nationality_code',
    'date_of_birth',
    'gender',
    'preferred_locale',
    'address_line1',
    'address_line2',
    'city',
    'state',
    'postal_code',
    'country_code',
])]
final class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    /**
     * @return HasMany<GuestNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(GuestNote::class);
    }

    /**
     * @return HasMany<GuestIdentityDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(GuestIdentityDocument::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeNotMerged(Builder $query): void
    {
        $query->whereNull('guests.merged_into_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeBlacklisted(Builder $query): void
    {
        $query->whereNotNull('guests.blacklisted_at');
    }

    /**
     * Guests whose name, email or phone contains the text. Phone numbers ignore punctuation.
     *
     * @param  Builder<self>  $query
     */
    public function scopeMatchingText(Builder $query, string $text): void
    {
        $text = trim($text);
        $pattern = SearchPattern::contains($text);
        $phoneText = (string) preg_replace('/[\s()-]+/', '', $text);
        $phonePattern = $phoneText !== '' ? SearchPattern::contains($phoneText) : null;

        $query->where(function (Builder $query) use ($pattern, $phonePattern): void {
            $query->where('guests.full_name', 'ilike', $pattern)
                ->orWhere('guests.email', 'ilike', $pattern);

            if ($phonePattern !== null) {
                $query->orWhere('guests.phone', 'ilike', $phonePattern);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'merged_into_id' => 'integer',
            'date_of_birth' => 'immutable_date',
            'gender' => Gender::class,
            'preferred_locale' => Locale::class,
            'is_vip' => 'boolean',
            'blacklisted_at' => 'immutable_datetime',
            'marketing_consent_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
        ];
    }
}
