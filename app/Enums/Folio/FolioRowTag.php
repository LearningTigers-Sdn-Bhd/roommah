<?php

declare(strict_types=1);

namespace App\Enums\Folio;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum FolioRowTag: string
{
    case Scheduled = 'scheduled';
    case Overridden = 'overridden';
    case Reversed = 'reversed';
    case Reversal = 'reversal';
    case Refund = 'refund';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Scheduled'),
            self::Overridden => __('Overridden'),
            self::Reversed => __('Reversed'),
            self::Reversal => __('Reversal'),
            self::Refund => __('Refund'),
            self::Manual => __('Manual entry'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Scheduled, self::Manual => 'neutral',
            self::Overridden, self::Reversed, self::Reversal => 'warning',
            self::Refund => 'info',
        };
    }
}
