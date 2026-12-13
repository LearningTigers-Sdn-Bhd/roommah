<?php

declare(strict_types=1);

namespace App\Models\Registration;

use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use App\Models\Reservations\UnitGuest;
use Carbon\CarbonImmutable;
use Database\Factories\Registration\RegistrationCardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * The registration card for one guest on one reservation unit.
 * A signed card holds a frozen `snapshot` and private signature/PDF media.
 *
 * @property int $id
 * @property int $property_id
 * @property int $unit_guest_id
 * @property string|null $number
 * @property RegistrationCardStatus $status
 * @property int|null $identity_document_id
 * @property int|null $terms_id
 * @property string|null $vehicle_plate
 * @property string|null $remarks
 * @property CarbonImmutable|null $signed_at
 * @property string|null $signer_name
 * @property string|null $signature_sha256
 * @property string|null $signing_token_hash
 * @property CarbonImmutable|null $signing_token_expires_at
 * @property CarbonImmutable|null $signing_token_sent_at
 * @property string|null $void_reason
 * @property CarbonImmutable|null $voided_at
 * @property array<string, mixed>|null $snapshot
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read UnitGuest $unitGuest
 * @property-read RegistrationCardTerms|null $terms
 * @property-read GuestIdentityDocument|null $identityDocument
 */
#[Hidden(['signing_token_hash'])]
#[Fillable(['vehicle_plate', 'remarks'])]
final class RegistrationCard extends Model implements HasMedia
{
    /** @use HasFactory<RegistrationCardFactory> */
    use HasFactory, InteractsWithMedia;

    public const string SIGNATURE = 'signature';

    public const string PDF = 'pdf';

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::SIGNATURE)
            ->useDisk('local')
            ->acceptsMimeTypes(['image/png'])
            ->singleFile();

        $this->addMediaCollection(self::PDF)
            ->useDisk('local')
            ->acceptsMimeTypes(['application/pdf'])
            ->singleFile();
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<UnitGuest, $this>
     */
    public function unitGuest(): BelongsTo
    {
        return $this->belongsTo(UnitGuest::class);
    }

    /**
     * @return BelongsTo<RegistrationCardTerms, $this>
     */
    public function terms(): BelongsTo
    {
        return $this->belongsTo(RegistrationCardTerms::class, 'terms_id');
    }

    /**
     * @return BelongsTo<GuestIdentityDocument, $this>
     */
    public function identityDocument(): BelongsTo
    {
        return $this->belongsTo(GuestIdentityDocument::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'unit_guest_id' => 'integer',
            'identity_document_id' => 'integer',
            'terms_id' => 'integer',
            'status' => RegistrationCardStatus::class,
            'signed_at' => 'immutable_datetime',
            'signing_token_expires_at' => 'immutable_datetime',
            'signing_token_sent_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'snapshot' => 'array',
        ];
    }
}
