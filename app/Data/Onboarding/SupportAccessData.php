<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use App\Enums\Platform\SupportReason;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class SupportAccessData extends Data
{
    public function __construct(
        public string $actorName,
        public string $staffName,
        public SupportReason $reason,
        public string $expiresAt,
    ) {}
}
