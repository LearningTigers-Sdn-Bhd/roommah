<?php

declare(strict_types=1);

namespace App\Data\Guests;

use App\Models\Guests\Guest;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Guest profile fields filled from a matched suggestion.
 */
#[TypeScript]
final class GuestProfileData extends Data
{
    public function __construct(
        public ?string $nationalityCode,
        public ?string $dateOfBirth,
        public ?string $gender,
        public ?string $preferredLocale,
        public ?string $addressLine1,
        public ?string $addressLine2,
        public ?string $city,
        public ?string $state,
        public ?string $postalCode,
        public ?string $countryCode,
        public ?string $blacklistReason,
    ) {}

    public static function fromModel(Guest $guest): self
    {
        return new self(
            nationalityCode: $guest->nationality_code,
            dateOfBirth: $guest->date_of_birth?->toDateString(),
            gender: $guest->gender?->value,
            preferredLocale: $guest->preferred_locale?->value,
            addressLine1: $guest->address_line1,
            addressLine2: $guest->address_line2,
            city: $guest->city,
            state: $guest->state,
            postalCode: $guest->postal_code,
            countryCode: $guest->country_code,
            blacklistReason: $guest->blacklist_reason,
        );
    }
}
