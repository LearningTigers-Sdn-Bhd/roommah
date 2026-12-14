<?php

declare(strict_types=1);

namespace App\Enums\Reports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ColumnAlign: string
{
    case Left = 'left';
    case Center = 'center';
    case Right = 'right';

    public function label(): string
    {
        return match ($this) {
            self::Left => __('Left'),
            self::Center => __('Center'),
            self::Right => __('Right'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $align): array => ['value' => $align->value, 'label' => $align->label()],
            self::cases(),
        );
    }
}
