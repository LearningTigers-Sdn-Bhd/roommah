<?php

declare(strict_types=1);

namespace App\Enums\Property;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PdfFont: string
{
    case Office = 'office';
    case Modern = 'modern';
    case Fancy = 'fancy';
    case Handwritten = 'handwritten';

    public function label(): string
    {
        return match ($this) {
            self::Office => __('Office'),
            self::Modern => __('Modern'),
            self::Fancy => __('Fancy'),
            self::Handwritten => __('Handwritten'),
        };
    }

    public function cssFamily(): string
    {
        return match ($this) {
            self::Office => 'DejaVu Serif, Georgia, serif',
            self::Modern => 'DejaVu Sans, Helvetica, sans-serif',
            self::Fancy => 'DejaVu Serif, Times, serif',
            self::Handwritten => 'DejaVu Sans, cursive, sans-serif',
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
