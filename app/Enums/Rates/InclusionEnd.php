<?php

declare(strict_types=1);

namespace App\Enums\Rates;

use Carbon\CarbonImmutable;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The last date a rate plan inclusion is served, counted from a unit's departure.
 */
#[TypeScript]
enum InclusionEnd: string
{
    case DepartureDay = 'departure_day';
    case NightBeforeDeparture = 'night_before_departure';

    public function label(): string
    {
        return match ($this) {
            self::DepartureDay => __('Departure day'),
            self::NightBeforeDeparture => __('Night before departure'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $end): array => ['value' => $end->value, 'label' => $end->label()],
            self::cases(),
        );
    }

    public function lastDate(CarbonImmutable $departure): CarbonImmutable
    {
        return match ($this) {
            self::DepartureDay => $departure->startOfDay(),
            self::NightBeforeDeparture => $departure->startOfDay()->subDay(),
        };
    }
}
