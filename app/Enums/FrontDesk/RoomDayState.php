<?php

declare(strict_types=1);

namespace App\Enums\FrontDesk;

/**
 * Room View single-date occupancy state classifications.
 */
enum RoomDayState: string
{
    case Arriving = 'arriving';
    case InHouse = 'in_house';
    case Departing = 'departing';
    case Vacant = 'vacant';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Arriving => (string) __('Arriving'),
            self::InHouse => (string) __('In house'),
            self::Departing => (string) __('Departing'),
            self::Vacant => (string) __('Vacant'),
            self::Blocked => (string) __('Blocked'),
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
