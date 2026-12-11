<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ChargingUnit: string
{
    case PerItem = 'per_item';
    case PerNight = 'per_night';
    case PerStay = 'per_stay';
    case PerGuestNight = 'per_guest_night';
    case PerGuest = 'per_guest';

    public function label(): string
    {
        return match ($this) {
            self::PerItem => __('Per item'),
            self::PerNight => __('Per night'),
            self::PerStay => __('Per stay'),
            self::PerGuestNight => __('Per guest per night'),
            self::PerGuest => __('Per guest'),
        };
    }

    public function pricesChildren(): bool
    {
        return in_array($this, [self::PerGuest, self::PerGuestNight], true);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $unit): array => ['value' => $unit->value, 'label' => $unit->label()],
            self::cases(),
        );
    }
}
