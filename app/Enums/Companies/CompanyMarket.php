<?php

declare(strict_types=1);

namespace App\Enums\Companies;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CompanyMarket: string
{
    case Local = 'local';
    case International = 'international';

    public function label(): string
    {
        return match ($this) {
            self::Local => __('Local'),
            self::International => __('International'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $market): array => ['value' => $market->value, 'label' => $market->label()],
            self::cases(),
        );
    }
}
