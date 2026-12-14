<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CostScope: string
{
    case AllUnits = 'all_units';
    case ChosenUnits = 'chosen_units';

    public function label(): string
    {
        return match ($this) {
            self::AllUnits => __('All units'),
            self::ChosenUnits => __('Chosen units'),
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
