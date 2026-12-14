<?php

declare(strict_types=1);

namespace App\Enums\Channels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where the background structure sync of one property stands. Kept in the cache while the admin watches; it is not a
 * record of what Channex holds.
 */
#[TypeScript]
enum ChannelSyncState: string
{
    case Idle = 'idle';
    case Queued = 'queued';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return in_array($this, [self::Queued, self::Running], true);
    }
}
