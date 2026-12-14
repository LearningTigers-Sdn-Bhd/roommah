<?php

declare(strict_types=1);

namespace App\Enums\CityLedger;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ArInvoiceStatus: string
{
    case Open = 'open';
    case Settled = 'settled';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Settled => __('Settled'),
            self::Void => __('Void'),
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Open => [self::Settled, self::Void],
            self::Settled => [self::Open, self::Void],
            self::Void => [],
        }, true);
    }
}
