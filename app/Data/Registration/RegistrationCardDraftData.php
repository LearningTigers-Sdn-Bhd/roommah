<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Data\Guests\IdentityDocumentInputData;

final readonly class RegistrationCardDraftData
{
    public function __construct(
        public ?int $identityDocumentId = null,
        public ?IdentityDocumentInputData $identity = null,
        public ?string $vehiclePlate = null,
        public ?string $remarks = null,
    ) {}
}
