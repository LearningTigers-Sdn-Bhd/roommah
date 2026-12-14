<?php

declare(strict_types=1);

namespace App\Data\Channels;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Owner-facing channel status row. Intentionally omits Channex identifiers, hotel IDs,
 * configuration internals, and admin errors.
 */
#[TypeScript]
final class ChannelOwnerOtaData extends Data
{
    public function __construct(
        public int $otaChannelId,
        public string $name,
        public string $status,
        public string $statusLabel,
        public ?string $since,
        public int $bookings30d,
    ) {}
}
