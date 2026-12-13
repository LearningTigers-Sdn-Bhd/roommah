<?php

declare(strict_types=1);

namespace App\Enums\Housekeeping;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum HousekeepingStay: string
{
    case Turnover = 'turnover';
    case DueOut = 'due_out';
    case Arriving = 'arriving';
    case InHouse = 'in_house';
    case CheckedOut = 'checked_out';
    case Vacant = 'vacant';

    public function label(): string
    {
        return match ($this) {
            self::Turnover => __('Due out & Arriving'),
            self::DueOut => __('Due out'),
            self::Arriving => __('Arriving'),
            self::InHouse => __('In house'),
            self::CheckedOut => __('Checked out'),
            self::Vacant => __('Vacant'),
        };
    }
}
