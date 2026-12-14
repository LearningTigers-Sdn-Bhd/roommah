<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Data\Guests\IdentityDocumentInputData;
use App\Enums\Property\Locale;
use SensitiveParameter;

final readonly class SignRegistrationCardData
{
    /**
     * @param  array<string, mixed>  $profile
     * @param  list<int>  $ticks
     */
    public function __construct(
        #[SensitiveParameter] public array $profile,
        #[SensitiveParameter] public ?IdentityDocumentInputData $identity,
        public ?int $identityDocumentId,
        public ?string $vehiclePlate,
        public ?string $remarks,
        public bool $marketingConsent,
        public Locale $locale,
        public array $ticks,
        #[SensitiveParameter] public string $signature,
        #[SensitiveParameter] public string $signerName,
        public ?int $expectedTermsId = null,
    ) {}
}
