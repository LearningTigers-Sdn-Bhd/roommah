<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RemarkKind: string
{
    case Housekeeping = 'housekeeping';
    case Dietary = 'dietary';
    case Package = 'package';
    case Payment = 'payment';

    public function label(): string
    {
        return match ($this) {
            self::Housekeeping => __('Housekeeping'),
            self::Dietary => __('Dietary'),
            self::Package => __('Package'),
            self::Payment => __('Payment'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()],
            self::cases(),
        );
    }
}
