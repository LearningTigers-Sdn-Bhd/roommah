<?php

declare(strict_types=1);

namespace App\Data\SelfCheckIn;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GuestPinData extends Data
{
    /** @param 'unavailable'|'pending'|'failed'|'ready' $status */
    public function __construct(
        public string $status,
        public ?string $code = null,
        public ?string $validFrom = null,
        public ?string $validUntil = null,
        public ?string $roomNumber = null,
        public bool $retryable = false,
    ) {}
}
