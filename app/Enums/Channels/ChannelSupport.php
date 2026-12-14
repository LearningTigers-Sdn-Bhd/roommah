<?php

declare(strict_types=1);

namespace App\Enums\Channels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How well a room type and rate plan pair fits a channel manager. Flattened pairs are sent in a simpler form.
 */
#[TypeScript]
enum ChannelSupport: string
{
    case Full = 'full';
    case Flattened = 'flattened';
    case Unsupported = 'unsupported';

    public function label(): string
    {
        return match ($this) {
            self::Full => __('Full'),
            self::Flattened => __('Flattened'),
            self::Unsupported => __('Not sent'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Full => 'success',
            self::Flattened => 'info',
            self::Unsupported => 'neutral',
        };
    }

    /**
     * Whether pairs with this result are sent to the channel manager.
     */
    public function isSent(): bool
    {
        return $this !== self::Unsupported;
    }
}
