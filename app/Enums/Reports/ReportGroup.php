<?php

declare(strict_types=1);

namespace App\Enums\Reports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReportGroup: string
{
    case Day = 'day';
    case Month = 'month';

    public function label(): string
    {
        return match ($this) {
            self::Day => __('By day'),
            self::Month => __('By month'),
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
