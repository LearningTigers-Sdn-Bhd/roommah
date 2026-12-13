<?php

declare(strict_types=1);

namespace App\Enums\Registration;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RegistrationCardFieldGroup: string
{
    case Guest = 'guest';
    case Stay = 'stay';
    case Prices = 'prices';

    public function label(): string
    {
        return match ($this) {
            self::Guest => __('Guest details'),
            self::Stay => __('Stay details'),
            self::Prices => __('Prices'),
        };
    }
}
