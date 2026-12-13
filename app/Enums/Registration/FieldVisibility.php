<?php

declare(strict_types=1);

namespace App\Enums\Registration;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum FieldVisibility: string
{
    case Hidden = 'hidden';
    case Optional = 'optional';
    case Required = 'required';

    public function label(): string
    {
        return match ($this) {
            self::Hidden => __('Hidden'),
            self::Optional => __('Optional'),
            self::Required => __('Required'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $visibility): array => ['value' => $visibility->value, 'label' => $visibility->label()],
            self::cases(),
        );
    }
}
