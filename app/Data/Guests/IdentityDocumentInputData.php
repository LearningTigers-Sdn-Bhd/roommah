<?php

declare(strict_types=1);

namespace App\Data\Guests;

use App\Enums\Guests\IdentityDocumentType;
use Spatie\LaravelData\Data;

/**
 * Validated identity document input with normalized number. Scans are passed separately.
 */
final class IdentityDocumentInputData extends Data
{
    public function __construct(
        public IdentityDocumentType $type,
        public string $number,
        public ?string $issuingCountryCode,
        public ?string $expiresOn,
    ) {}
}
