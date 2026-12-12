<?php

declare(strict_types=1);

namespace App\Models\Guests;

use App\Enums\Guests\IdentityDocumentType;
use App\Models\Property\Property;
use App\Services\Guests\IdentityNumber;
use Carbon\CarbonImmutable;
use Database\Factories\Guests\GuestIdentityDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A guest's identity document. The normalized number is stored via Laravel's encrypted cast
 * and indexed by a property-scoped HMAC-SHA256 digest (`number_hmac`).
 *
 * @property int $id
 * @property int $property_id
 * @property int $guest_id
 * @property IdentityDocumentType $type
 * @property string $number
 * @property string $number_hmac
 * @property string|null $issuing_country_code
 * @property CarbonImmutable|null $expires_on
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read Guest $guest
 */
#[Hidden(['number', 'number_hmac'])]
#[Fillable(['type', 'number', 'issuing_country_code', 'expires_on'])]
final class GuestIdentityDocument extends Model implements HasMedia
{
    /** @use HasFactory<GuestIdentityDocumentFactory> */
    use HasFactory, InteractsWithMedia;

    public const string FRONT_SCAN = 'id_front';

    public const string BACK_SCAN = 'id_back';

    /**
     * Scan files can be 10 MB each. Images and PDFs only.
     *
     * @var list<string>
     */
    public const array SCAN_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * Scans are stored on the private disk. Replacement/removal is managed
     * transactionally in Actions so rollbacks never delete a previous scan.
     */
    public function registerMediaCollections(): void
    {
        foreach ([self::FRONT_SCAN, self::BACK_SCAN] as $collection) {
            $this->addMediaCollection($collection)
                ->acceptsMimeTypes(self::SCAN_MIME_TYPES)
                ->useDisk('local');
        }
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeForNumber(Builder $query, int $propertyId, string $number, ?IdentityNumber $identityNumber = null): void
    {
        $identityNumber ??= new IdentityNumber;

        $query->where('guest_identity_documents.property_id', $propertyId)
            ->where('guest_identity_documents.number_hmac', $identityNumber->hmac($propertyId, $number));
    }

    public function formattedNumber(): string
    {
        return $this->type->formatNumber($this->number);
    }

    public function maskedNumber(): string
    {
        return (new IdentityNumber)->mask($this->number);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'guest_id' => 'integer',
            'type' => IdentityDocumentType::class,
            'number' => 'encrypted',
            'expires_on' => 'immutable_date',
        ];
    }
}
