<?php

declare(strict_types=1);

namespace App\Enums\FrontDesk;

/**
 * Which occupancy summary rows are displayed when a property has both private rooms and shared dorm beds.
 */
enum TimelineOccupancyRows: string
{
    case Total = 'total';
    case Split = 'split';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Total => (string) __('Total'),
            self::Split => (string) __('Split'),
            self::Both => (string) __('Both'),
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
