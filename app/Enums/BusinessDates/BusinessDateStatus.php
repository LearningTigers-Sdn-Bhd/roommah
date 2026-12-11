<?php

declare(strict_types=1);

namespace App\Enums\BusinessDates;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum BusinessDateStatus: string
{
    case Open = 'open';
    case Auditing = 'auditing';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Auditing => __('Auditing'),
            self::Closed => __('Closed'),
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Open => $target === self::Auditing,
            self::Auditing => $target === self::Closed,
            self::Closed => false,
        };
    }
}
