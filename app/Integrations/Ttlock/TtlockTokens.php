<?php

declare(strict_types=1);

namespace App\Integrations\Ttlock;

use SensitiveParameter;

final readonly class TtlockTokens
{
    public function __construct(
        #[SensitiveParameter] public string $accessToken,
        #[SensitiveParameter] public string $refreshToken,
        public int $expiresIn,
    ) {}
}
