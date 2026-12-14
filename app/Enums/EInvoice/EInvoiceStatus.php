<?php

declare(strict_types=1);

namespace App\Enums\EInvoice;

enum EInvoiceStatus: string
{
    /** Saved before the call. LHDN may or may not have it. */
    case Pending = 'pending';
    /** LHDN accepted it and is still checking. */
    case Submitted = 'submitted';
    case Valid = 'valid';
    /** LHDN refused it, or it was never sent. Its number is not reused. */
    case Invalid = 'invalid';
    case Cancelled = 'cancelled';

    public function isLive(): bool
    {
        return match ($this) {
            self::Pending, self::Submitted, self::Valid => true,
            self::Invalid, self::Cancelled => false,
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [self::Submitted, self::Valid, self::Invalid], true),
            self::Submitted => in_array($next, [self::Valid, self::Invalid], true),
            self::Valid => $next === self::Cancelled,
            self::Invalid, self::Cancelled => false,
        };
    }
}
