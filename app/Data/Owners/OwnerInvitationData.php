<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OwnerInvitationData extends Data
{
    public function __construct(
        public int $linkId,
        public string $propertyName,
        public string $ownerName,
    ) {}
}
