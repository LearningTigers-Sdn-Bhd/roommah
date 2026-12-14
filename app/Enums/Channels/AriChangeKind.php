<?php

declare(strict_types=1);

namespace App\Enums\Channels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What an outbox change in `channel_ari_changes` asks the flush to send again. Rates and restrictions travel in one
 * `/restrictions` call; availability has its own `/availability` call.
 */
#[TypeScript]
enum AriChangeKind: string
{
    case Availability = 'availability';
    case Rates = 'rates';
    case Restrictions = 'restrictions';

    public function label(): string
    {
        return match ($this) {
            self::Availability => __('Availability'),
            self::Rates => __('Rates'),
            self::Restrictions => __('Restrictions'),
        };
    }

    public function isRestrictionCall(): bool
    {
        return $this !== self::Availability;
    }
}
