<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One online refund shown above the folio rows. `failureReason` explains why Curlec has not completed it yet.
 */
#[TypeScript]
final class OnlineRefundData extends Data
{
    public function __construct(
        public int $id,
        public string $amount,
        public string $status,
        public string $statusLabel,
        public string $statusTone,
        public ?string $failureReason,
        public bool $canRetry,
    ) {}
}
