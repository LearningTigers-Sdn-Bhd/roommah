<?php

declare(strict_types=1);

namespace App\Data\Guests;

use App\Models\Guests\GuestIdentityDocument;
use App\Services\Guests\CountryOptions;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An identity document for page props. Ordinary page props only ever carry the masked number.
 * Expects the `media` relation to be loaded.
 */
#[TypeScript]
final class GuestIdentityDocumentData extends Data
{
    public function __construct(
        public int $id,
        public string $type,
        public string $typeLabel,
        public string $maskedNumber,
        public ?string $number,
        public ?string $issuingCountryCode,
        public ?string $issuingCountryName,
        public ?string $expiresOn,
        public bool $isExpired,
        public bool $hasFrontScan,
        public bool $hasBackScan,
    ) {}

    /**
     * @param  string  $today  The property's date as `Y-m-d`.
     */
    public static function fromModel(GuestIdentityDocument $document, string $today, ?CountryOptions $countries = null): self
    {
        $countries ??= new CountryOptions;
        $expiresOn = $document->expires_on?->toDateString();

        return new self(
            id: $document->id,
            type: $document->type->value,
            typeLabel: $document->type->label(),
            maskedNumber: $document->maskedNumber(),
            number: null,
            issuingCountryCode: $document->issuing_country_code,
            issuingCountryName: $countries->name($document->issuing_country_code),
            expiresOn: $expiresOn,
            isExpired: $expiresOn !== null && $expiresOn < $today,
            hasFrontScan: $document->hasMedia(GuestIdentityDocument::FRONT_SCAN),
            hasBackScan: $document->hasMedia(GuestIdentityDocument::BACK_SCAN),
        );
    }
}
