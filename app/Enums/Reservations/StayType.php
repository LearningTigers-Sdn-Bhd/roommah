<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum StayType: string
{
    case Overnight = 'overnight';
    case DayUse = 'day_use';

    public function label(): string
    {
        return match ($this) {
            self::Overnight => __('Overnight'),
            self::DayUse => __('Day use'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
