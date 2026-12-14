<?php

declare(strict_types=1);

namespace App\Enums\BookingEngine;

enum SiteTemplateStatus: string
{
    case Draft = 'draft';
    case Available = 'available';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Available => __('Available'),
            self::Retired => __('Retired'),
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Draft => [self::Available],
            self::Available => [self::Draft, self::Retired],
            self::Retired => [self::Available],
        }, true);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
