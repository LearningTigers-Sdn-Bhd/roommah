<?php

declare(strict_types=1);

namespace App\Enums\Registration;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RegistrationCardHeader: string
{
    case Compact = 'compact';
    case Normal = 'normal';

    public function label(): string
    {
        return match ($this) {
            self::Compact => __('Compact'),
            self::Normal => __('Normal'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Compact => __('A small logo and the property name on one line'),
            self::Normal => __('The same header as your other documents'),
        };
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'description' => $case->description(),
            ],
            self::cases(),
        );
    }
}
