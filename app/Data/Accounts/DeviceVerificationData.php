<?php

declare(strict_types=1);

namespace App\Data\Accounts;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class DeviceVerificationData extends Data
{
    public function __construct(
        public string $email,
        public int $resendInSeconds,
    ) {}
}
