<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CostAllocation: string
{
    case Equally = 'equally';
    case ByNights = 'by_nights';

    public function label(): string
    {
        return match ($this) {
            self::Equally => __('Equally'),
            self::ByNights => __('By nights booked'),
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
