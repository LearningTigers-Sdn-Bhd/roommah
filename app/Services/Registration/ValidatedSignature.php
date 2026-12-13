<?php

declare(strict_types=1);

namespace App\Services\Registration;

/**
 * Validated PNG signature bytes and metadata.
 */
final readonly class ValidatedSignature
{
    public function __construct(
        public string $bytes,
        public string $sha256,
        public int $width,
        public int $height,
        public int $sizeBytes,
    ) {}
}
