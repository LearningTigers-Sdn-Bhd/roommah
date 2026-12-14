<?php

declare(strict_types=1);

namespace App\Enums\Reports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReportGroup: string
{
    case Day = 'day';
    case Month = 'month';
    case RoomType = 'room_type';
    case Source = 'source';
    case RatePlan = 'rate_plan';
    case Status = 'status';
    case BookingDate = 'booking_date';

    public function label(): string
    {
        return match ($this) {
            self::Day => __('By day'),
            self::Month => __('By month'),
            self::RoomType => __('By room type'),
            self::Source => __('By source'),
            self::RatePlan => __('By rate plan'),
            self::Status => __('By status'),
            self::BookingDate => __('By booking date'),
        };
    }

    /**
     * @param  list<self>  $groups
     * @return list<array{value: string, label: string}>
     */
    public static function options(array $groups): array
    {
        return array_map(
            static fn (self $group): array => ['value' => $group->value, 'label' => $group->label()],
            $groups,
        );
    }
}
