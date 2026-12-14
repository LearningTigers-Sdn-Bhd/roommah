<?php

declare(strict_types=1);

namespace App\Enums\Channels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The channel manager provider. Roommah uses Channex only: OTA logins are never stored (SEC-02).
 */
#[TypeScript]
enum ChannelProvider: string
{
    case Channex = 'channex';

    public function label(): string
    {
        return match ($this) {
            self::Channex => __('Channex'),
        };
    }
}
