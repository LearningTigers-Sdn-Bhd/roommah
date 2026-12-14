<?php

declare(strict_types=1);

namespace App\Enums\Transportation;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RunJobType: string
{
    case Diesel = 'diesel';
    case Linen = 'linen';
    case Supplies = 'supplies';
    case Staff = 'staff';
    case Maintenance = 'maintenance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Diesel => __('Diesel'),
            self::Linen => __('Linen'),
            self::Supplies => __('Supplies'),
            self::Staff => __('Staff'),
            self::Maintenance => __('Maintenance'),
            self::Other => __('Other'),
        };
    }

    public function needsNote(): bool
    {
        return $this === self::Other;
    }
}
