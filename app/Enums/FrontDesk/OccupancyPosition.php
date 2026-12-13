<?php

declare(strict_types=1);

namespace App\Enums\FrontDesk;

/**
 * Vertical placement of the occupancy summary rows on the Timeline View.
 */
enum OccupancyPosition: string
{
    case Top = 'top';
    case Bottom = 'bottom';

    public function label(): string
    {
        return match ($this) {
            self::Top => (string) __('Top'),
            self::Bottom => (string) __('Bottom'),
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
