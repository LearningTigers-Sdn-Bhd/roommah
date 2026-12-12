<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CollectedTaxesPayer: string
{
    case Company = 'company';
    case Guest = 'guest';

    public function label(): string
    {
        return match ($this) {
            self::Company => __('Company pays'),
            self::Guest => __('Guest pays'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $payer): array => ['value' => $payer->value, 'label' => $payer->label()],
            self::cases(),
        );
    }
}
