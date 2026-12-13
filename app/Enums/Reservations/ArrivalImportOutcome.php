<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ArrivalImportOutcome: string
{
    case PastInHouse = 'past_in_house';
    case PastCheckedOut = 'past_checked_out';
    case Booking = 'booking';
    case AlreadyImported = 'already_imported';
    case Skipped = 'skipped';
    case BlockedDependency = 'blocked_dependency';

    public function label(): string
    {
        return match ($this) {
            self::PastInHouse => __('Past arrival, in house'),
            self::PastCheckedOut => __('Past stay, checked out'),
            self::Booking => __('Booking'),
            self::AlreadyImported => __('Already imported'),
            self::Skipped => __('Skipped'),
            self::BlockedDependency => __('Blocked dependency'),
        };
    }

    public function imports(): bool
    {
        return $this === self::Booking || $this->isPastStay();
    }

    public function isPastStay(): bool
    {
        return in_array($this, [self::PastInHouse, self::PastCheckedOut], true);
    }

    public function blocksImport(): bool
    {
        return $this === self::BlockedDependency;
    }
}
