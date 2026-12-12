<?php

declare(strict_types=1);

namespace App\Enums\Property;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PdfTableStyle: string
{
    case Minimal = 'minimal';
    case Lined = 'lined';
    case Shaded = 'shaded';

    public function label(): string
    {
        return match ($this) {
            self::Minimal => __('Minimal'),
            self::Lined => __('Lined'),
            self::Shaded => __('Shaded'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
