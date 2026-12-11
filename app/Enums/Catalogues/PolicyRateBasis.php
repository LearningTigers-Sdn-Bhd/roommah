<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PolicyRateBasis: string
{
    case BookedRate = 'booked_rate';
    case CurrentRate = 'current_rate';

    public function label(): string
    {
        return match ($this) {
            self::BookedRate => __('Booked rate'),
            self::CurrentRate => __('Current rate'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $basis): array => ['value' => $basis->value, 'label' => $basis->label()],
            self::cases(),
        );
    }
}
