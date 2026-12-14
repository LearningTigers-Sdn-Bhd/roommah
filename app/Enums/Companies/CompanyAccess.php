<?php

declare(strict_types=1);

namespace App\Enums\Companies;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Who may use a rate plan: everyone, every company, or only the companies listed on the plan.
 * Selected is only for a derived plan of the same property.
 */
#[TypeScript]
enum CompanyAccess: string
{
    case Everyone = 'everyone';
    case All = 'all';
    case Selected = 'selected';

    public function label(): string
    {
        return match ($this) {
            self::Everyone => __('Everyone'),
            self::All => __('All companies'),
            self::Selected => __('Only these companies'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $access): array => ['value' => $access->value, 'label' => $access->label()],
            self::cases(),
        );
    }
}
