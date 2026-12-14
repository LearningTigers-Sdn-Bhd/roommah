<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum OwnerStatementStatus: string
{
    case Issued = 'issued';
    case Superseded = 'superseded';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Issued => __('Issued'),
            self::Superseded => __('Superseded'),
            self::Voided => __('Voided'),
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
