<?php

declare(strict_types=1);

namespace App\Data\Registration;

final readonly class IssuedSigningLinkData
{
    public function __construct(
        public string $token,
        public string $url,
        public string $expiresAt,
        public bool $sentByEmail,
    ) {}
}
