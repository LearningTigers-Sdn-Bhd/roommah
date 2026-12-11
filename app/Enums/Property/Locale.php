<?php

declare(strict_types=1);

namespace App\Enums\Property;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum Locale: string
{
    case English = 'en';
    case Malay = 'ms';

    public function label(): string
    {
        return match ($this) {
            self::English => __('English'),
            self::Malay => __('Bahasa Malaysia'),
        };
    }
}
