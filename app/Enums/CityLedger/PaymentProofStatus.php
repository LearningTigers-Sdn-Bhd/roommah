<?php

declare(strict_types=1);

namespace App\Enums\CityLedger;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PaymentProofStatus: string
{
    case Submitted = 'submitted';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => __('Waiting for a check'),
            self::Accepted => __('Accepted'),
            self::Rejected => __('Rejected'),
        };
    }
}
