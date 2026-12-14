<?php

declare(strict_types=1);

namespace App\Enums\Reports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The tabs of the Guest list page. The value is the `?tab` slug; each tab is its own report, with its own layout and
 * exports.
 */
#[TypeScript]
enum GuestListTab: string
{
    case Arrivals = 'arrivals';
    case InHouse = 'in-house';
    case Departures = 'departures';
    case CheckedOut = 'checked-out';

    public static function fromQuery(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Arrivals) : self::Arrivals;
    }

    public function reportKey(): ReportKey
    {
        return match ($this) {
            self::Arrivals => ReportKey::Arrivals,
            self::InHouse => ReportKey::InHouse,
            self::Departures => ReportKey::Departures,
            self::CheckedOut => ReportKey::CheckedOut,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Arrivals => __('Arrivals'),
            self::InHouse => __('In-house'),
            self::Departures => __('Departures'),
            self::CheckedOut => __('Checked out'),
        };
    }
}
