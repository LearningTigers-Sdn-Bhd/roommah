<?php

declare(strict_types=1);

namespace App\Enums\FrontDesk;

/**
 * Row and card grouping modes shared by Timeline View and Room View.
 */
enum StayViewGrouping: string
{
    case None = 'none';
    case RoomGroup = 'room_group';
    case RoomType = 'room_type';

    public function label(): string
    {
        return match ($this) {
            self::None => (string) __('None'),
            self::RoomGroup => (string) __('Room group'),
            self::RoomType => (string) __('Room type'),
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
