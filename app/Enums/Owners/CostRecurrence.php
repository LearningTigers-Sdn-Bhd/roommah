<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CostRecurrence: string
{
    case Once = 'once';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Once => __('Once'),
            self::Monthly => __('Monthly'),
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
