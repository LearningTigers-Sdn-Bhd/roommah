<?php

declare(strict_types=1);

namespace App\Enums\FrontDesk;

/**
 * Time-range presets on the Dashboard Performance tab.
 */
enum PerformancePreset: string
{
    case SevenDays = '7d';
    case ThirtyDays = '30d';
    case Month = 'month';
    case LastMonth = 'last-month';
    case TwelveMonths = '12m';

    public static function default(): self
    {
        return self::Month;
    }

    public function label(): string
    {
        return match ($this) {
            self::SevenDays => (string) __('Last 7 days'),
            self::ThirtyDays => (string) __('Last 30 days'),
            self::Month => (string) __('This month'),
            self::LastMonth => (string) __('Last month'),
            self::TwelveMonths => (string) __('12 months'),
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
