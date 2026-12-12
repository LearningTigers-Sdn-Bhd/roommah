<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReservationStatus: string
{
    case Confirmed = 'confirmed';
    case InHouse = 'in_house';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * Derive the reservation status from its unit statuses. Live units are those not Cancelled or NoShow.
     *
     * @param  iterable<UnitStatus>  $units
     */
    public static function fromUnits(iterable $units): self
    {
        $statuses = [];

        foreach ($units as $unit) {
            $statuses[] = $unit;
        }

        if ($statuses === []) {
            return self::Confirmed;
        }

        if (array_all($statuses, static fn (UnitStatus $status): bool => $status === UnitStatus::Cancelled)) {
            return self::Cancelled;
        }

        $live = array_filter(
            $statuses,
            static fn (UnitStatus $status): bool => ! in_array($status, [UnitStatus::Cancelled, UnitStatus::NoShow], true),
        );

        return match (true) {
            $live === [] => self::Completed,
            in_array(UnitStatus::CheckedIn, $live, true) => self::InHouse,
            array_all($live, static fn (UnitStatus $status): bool => $status === UnitStatus::CheckedOut) => self::Completed,
            default => self::Confirmed,
        };
    }

    /**
     * @return list<string>
     */
    public static function openCases(): array
    {
        return [self::Confirmed->value, self::InHouse->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => __('Confirmed'),
            self::InHouse => __('In house'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
        };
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
