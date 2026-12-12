<?php

declare(strict_types=1);

namespace App\Enums\Property;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PdfFontSize: string
{
    case Small = 'small';
    case Medium = 'medium';
    case Large = 'large';

    public function label(): string
    {
        return match ($this) {
            self::Small => __('Small'),
            self::Medium => __('Medium'),
            self::Large => __('Large'),
        };
    }

    public function cssSize(): string
    {
        return match ($this) {
            self::Small => '10px',
            self::Medium => '12px',
            self::Large => '14px',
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
