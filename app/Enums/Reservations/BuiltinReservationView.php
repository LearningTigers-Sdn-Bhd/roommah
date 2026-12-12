<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum BuiltinReservationView: string
{
    case All = 'all';
    case Arrivals = 'arrivals';
    case Departures = 'departures';
    case InHouse = 'in_house';
    case Diet = 'diet';

    public function label(): string
    {
        return match ($this) {
            self::All => __('All'),
            self::Arrivals => __('Arrivals'),
            self::Departures => __('Departures'),
            self::InHouse => __('In house'),
            self::Diet => __('Diet'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::All => 'layout-grid',
            self::Arrivals => 'arrow-right',
            self::Departures => 'arrow-right-from-line',
            self::InHouse => 'home',
            self::Diet => 'utensils',
        };
    }

    public function rule(): ReservationViewRule
    {
        return match ($this) {
            self::All, self::Diet => ReservationViewRule::All,
            self::Arrivals => ReservationViewRule::Arrivals,
            self::Departures => ReservationViewRule::Departures,
            self::InHouse => ReservationViewRule::InHouse,
        };
    }

    public function defaultOffsetDays(): int
    {
        return 0;
    }

    public function defaultSpanDays(): ?int
    {
        return match ($this) {
            self::Arrivals, self::Departures => 1,
            default => null,
        };
    }

    public function defaultSort(): string
    {
        return match ($this) {
            self::Departures => 'departure',
            default => 'arrival',
        };
    }

    public function defaultRemarkKind(): ?RemarkKind
    {
        return $this === self::Diet ? RemarkKind::Dietary : null;
    }

    public function position(): int
    {
        return match ($this) {
            self::All => 0,
            self::Arrivals => 1,
            self::Departures => 2,
            self::InHouse => 3,
            self::Diet => 4,
        };
    }
}
