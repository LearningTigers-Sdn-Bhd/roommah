<?php

declare(strict_types=1);

namespace App\Enums\Channels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where a property stands with its channel manager. A property with no `channel_properties` row is NotSynced.
 */
#[TypeScript]
enum ChannelPropertyStatus: string
{
    case NotSynced = 'not_synced';
    case Synced = 'synced';
    case Paused = 'paused';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::NotSynced => __('Not synced'),
            self::Synced => __('Synced'),
            self::Paused => __('Paused'),
            self::Error => __('Error'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::NotSynced => 'neutral',
            self::Synced => 'success',
            self::Paused => 'warning',
            self::Error => 'danger',
        };
    }
}
