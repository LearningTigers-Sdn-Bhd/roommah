<?php

declare(strict_types=1);

namespace App\Enums\Rooms;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The housekeeping state of a room or bed. "Out of service" is not a status; it comes from
 * an open room block.
 */
#[TypeScript]
enum HousekeepingStatus: string
{
    case Clean = 'clean';
    case Dirty = 'dirty';
    case Inspected = 'inspected';

    public function label(): string
    {
        return match ($this) {
            self::Clean => __('Clean'),
            self::Dirty => __('Dirty'),
            self::Inspected => __('Inspected'),
        };
    }

    /**
     * Housekeeping moves Dirty > Clean > Inspected. Any room can become Dirty again.
     */
    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Dirty => [self::Clean],
            self::Clean => [self::Inspected, self::Dirty],
            self::Inspected => [self::Dirty],
        }, true);
    }
}
