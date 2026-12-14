<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum UnitOwnerLinkStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting to accept'),
            self::Active => __('Active'),
            self::Revoked => __('Revoked'),
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Revoked;
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [self::Active, self::Revoked], true),
            self::Active => $next === self::Revoked,
            self::Revoked => false,
        };
    }
}
