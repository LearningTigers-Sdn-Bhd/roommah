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

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $locale): array => ['value' => $locale->value, 'label' => $locale->label()],
            self::cases(),
        );
    }
}
