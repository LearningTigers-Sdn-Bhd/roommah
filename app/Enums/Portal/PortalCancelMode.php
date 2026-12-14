<?php

declare(strict_types=1);

namespace App\Enums\Portal;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a company user may do about a booking: cancel free, only ask the property, or nothing.
 */
#[TypeScript]
enum PortalCancelMode: string
{
    case Free = 'free';
    case Request = 'request';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Free => __('Free cancellation'),
            self::Request => __('Cancellation by request'),
            self::Closed => __('No cancellation'),
        };
    }
}
