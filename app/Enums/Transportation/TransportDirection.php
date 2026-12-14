<?php

declare(strict_types=1);

namespace App\Enums\Transportation;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum TransportDirection: string
{
    case In = 'in';
    case Out = 'out';

    public function label(TransportMode $mode): string
    {
        return match ($this) {
            self::In => $mode === TransportMode::Boat ? __('Boat in') : __('Transfer in'),
            self::Out => $mode === TransportMode::Boat ? __('Boat out') : __('Transfer out'),
        };
    }
}
