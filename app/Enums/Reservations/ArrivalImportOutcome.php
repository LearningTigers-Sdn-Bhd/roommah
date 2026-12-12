<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ArrivalImportOutcome: string
{
    case Booking = 'booking';
    case AlreadyImported = 'already_imported';
    case Skipped = 'skipped';
    case BlockedDependency = 'blocked_dependency';

    public function label(): string
    {
        return match ($this) {
            self::Booking => __('Booking'),
            self::AlreadyImported => __('Already imported'),
            self::Skipped => __('Skipped'),
            self::BlockedDependency => __('Blocked dependency'),
        };
    }

    public function imports(): bool
    {
        return $this === self::Booking;
    }

    public function blocksImport(): bool
    {
        return $this === self::BlockedDependency;
    }
}
