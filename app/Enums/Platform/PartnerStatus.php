<?php

declare(strict_types=1);

namespace App\Enums\Platform;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PartnerStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Suspended = 'suspended';
    case Revoked = 'revoked';

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Invited => in_array($target, [self::Active, self::Revoked], true),
            self::Active => $target === self::Suspended,
            self::Suspended => $target === self::Active,
            self::Revoked => false,
        };
    }
}
