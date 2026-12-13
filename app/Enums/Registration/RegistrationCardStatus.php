<?php

declare(strict_types=1);

namespace App\Enums\Registration;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RegistrationCardStatus: string
{
    case Draft = 'draft';
    case Signed = 'signed';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Signed => __('Signed'),
            self::Void => __('Void'),
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Draft => in_array($next, [self::Signed, self::Void], true),
            self::Signed => $next === self::Void,
            self::Void => false,
        };
    }
}
