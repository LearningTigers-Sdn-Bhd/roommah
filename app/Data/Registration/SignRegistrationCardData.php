<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Data\Guests\IdentityDocumentInputData;
use App\Enums\Property\Locale;

final readonly class SignRegistrationCardData
{
    /**
     * @param  array<string, mixed>  $profile
     * @param  list<int>  $ticks
     */
    public function __construct(
        public array $profile,
        public ?IdentityDocumentInputData $identity,
        public ?int $identityDocumentId,
        public ?string $vehiclePlate,
        public ?string $remarks,
        public bool $marketingConsent,
        public Locale $locale,
        public array $ticks,
        public string $signature,
        public string $signerName,
        public ?int $expectedTermsId = null,
    ) {}
}
