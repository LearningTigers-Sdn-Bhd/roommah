<?php

declare(strict_types=1);

namespace App\Enums\Rates;

use Carbon\CarbonImmutable;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The first date a rate plan inclusion is served, counted from a unit's arrival.
 */
#[TypeScript]
enum InclusionStart: string
{
    case ArrivalDay = 'arrival_day';
    case DayAfterArrival = 'day_after_arrival';

    public function label(): string
    {
        return match ($this) {
            self::ArrivalDay => __('Arrival day'),
            self::DayAfterArrival => __('Day after arrival'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $start): array => ['value' => $start->value, 'label' => $start->label()],
            self::cases(),
        );
    }

    public function firstDate(CarbonImmutable $arrival): CarbonImmutable
    {
        return match ($this) {
            self::ArrivalDay => $arrival->startOfDay(),
            self::DayAfterArrival => $arrival->startOfDay()->addDay(),
        };
    }
}
