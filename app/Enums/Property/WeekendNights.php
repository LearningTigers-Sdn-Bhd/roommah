<?php

declare(strict_types=1);

namespace App\Enums\Property;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum WeekendNights: string
{
    case FriSat = 'fri_sat';
    case SatSun = 'sat_sun';

    public function label(): string
    {
        return match ($this) {
            self::FriSat => __('Friday + Saturday'),
            self::SatSun => __('Saturday + Sunday'),
        };
    }

    /**
     * @return list<int>
     */
    public function isoWeekdays(): array
    {
        return match ($this) {
            self::FriSat => [5, 6],
            self::SatSun => [6, 7],
        };
    }
}
