<?php

declare(strict_types=1);

namespace App\Enums\Commissions;

use Carbon\CarbonImmutable;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CommissionPeriod: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Quarter = 'quarter';
    case Year = 'year';

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function range(CarbonImmutable $date): array
    {
        return match ($this) {
            self::Day => [$date, $date],
            self::Week => [$date->startOfWeek(CarbonImmutable::MONDAY), $date->endOfWeek(CarbonImmutable::SUNDAY)],
            self::Month => [$date->startOfMonth(), $date->endOfMonth()],
            self::Quarter => [$date->startOfQuarter(), $date->endOfQuarter()],
            self::Year => [$date->startOfYear(), $date->endOfYear()],
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(static fn (self $period): array => ['value' => $period->value, 'label' => match ($period) {
            self::Day => __('Day'),
            self::Week => __('Week'),
            self::Month => __('Month'),
            self::Quarter => __('Quarter'),
            self::Year => __('Year'),
        }], self::cases());
    }
}
