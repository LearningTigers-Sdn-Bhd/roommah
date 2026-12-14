<?php

declare(strict_types=1);

namespace App\Enums\Channels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a booking revision from the channel manager asks for. Channex calls the cancelled kind `cancelled`.
 */
#[TypeScript]
enum RevisionKind: string
{
    case New = 'new';
    case Modified = 'modified';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => __('New'),
            self::Modified => __('Modified'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::New => 'success',
            self::Modified => 'info',
            self::Cancelled => 'danger',
        };
    }
}
